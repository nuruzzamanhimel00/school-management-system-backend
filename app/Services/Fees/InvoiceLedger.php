<?php

namespace App\Services\Fees;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Models\FeeInvoice;
use App\Models\FeeInvoiceItem;
use App\Models\FineRule;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Student;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * Keeps invoice money consistent: totals and status, late fines and advance money.
 *
 * Everything that moves money runs in a transaction that first calls {@see lockStudent()}, which
 * serialises generation, payments, refunds, waivers and fine updates of one student.
 */
class InvoiceLedger
{
    /** Row lock held until the surrounding transaction ends. */
    public function lockStudent(int $studentId): void
    {
        Student::withTrashed()->whereKey($studentId)->lockForUpdate()->value('id');
    }

    /** Recompute total, due and status from subtotal, discount, fine and paid. */
    public function settle(FeeInvoice $invoice): void
    {
        $total = Money::toCents($invoice->subtotal) - Money::toCents($invoice->discount_total) + Money::toCents($invoice->fine_total);
        $paid = Money::toCents($invoice->paid_total);
        $due = max(0, $total - $paid);

        $invoice->total = Money::fromCents($total);

        if ($invoice->status === InvoiceStatus::Cancelled) {
            $invoice->due_total = Money::fromCents(0);
        } else {
            $invoice->due_total = Money::fromCents($due);
            $invoice->status = match (true) {
                $due === 0 => InvoiceStatus::Paid,
                $paid > 0 => InvoiceStatus::Partial,
                default => InvoiceStatus::Unpaid,
            };
        }

        $invoice->save();
    }

    /**
     * Late fine as of a date. Paid, cancelled and waived invoices never change; money already paid is never
     * taken back, and a date before the latest approved payment counts as that payment's date.
     */
    public function refreshFine(FeeInvoice $invoice, CarbonInterface $asOf): void
    {
        if ($invoice->fine_waived || ! in_array($invoice->status, [InvoiceStatus::Unpaid, InvoiceStatus::Partial], true)) {
            return;
        }

        $latest = Payment::query()->where('status', PaymentStatus::Approved)
            ->whereHas('allocations', fn ($q) => $q->where('fee_invoice_id', $invoice->id))
            ->max('payment_date');

        if ($latest !== null && Carbon::parse($latest)->greaterThan($asOf)) {
            $asOf = Carbon::parse($latest);
        }

        $rules = FineRule::query()->where('is_active', true)->get();
        $specific = $rules->whereNotNull('fee_type_id')->keyBy('fee_type_id');
        $general = $rules->whereNull('fee_type_id')->first();
        $items = $invoice->items()->get();
        $fines = [];
        $hasOwnRule = false;

        foreach ($items as $item) {
            $rule = $specific->get($item->fee_type_id);
            $hasOwnRule = $hasOwnRule || $rule !== null;
            $fines[$item->id] = $rule !== null && $this->base($item) > 0 ? $this->fineOf($rule, $invoice, $asOf) : 0;
        }

        if (! $hasOwnRule && $general !== null) {
            $first = $items->first(fn (FeeInvoiceItem $item): bool => $this->base($item) > 0);

            if ($first !== null) {
                $fines[$first->id] = $this->fineOf($general, $invoice, $asOf);
            }
        }

        $this->applyFines($invoice, $items, $fines);
    }

    /** Drop the unpaid part of the fine and stop new fines on this invoice. */
    public function waiveFine(FeeInvoice $invoice): void
    {
        $items = $invoice->items()->get();
        $invoice->fine_waived = true;
        $this->applyFines($invoice, $items, array_fill_keys($items->modelKeys(), 0));
    }

    /**
     * Pay an invoice from the student's advance money, oldest payment first. Money reserved by an open
     * refund request is left alone. Returns the paisa applied.
     */
    public function applyAdvance(FeeInvoice $invoice): int
    {
        $applied = 0;

        $payments = Payment::query()
            ->where('student_id', $invoice->student_id)->where('status', PaymentStatus::Approved)->where('advance_amount', '>', 0)
            ->orderBy('payment_date')->orderBy('id')->lockForUpdate()->get();

        foreach ($payments as $payment) {
            $due = Money::toCents($invoice->due_total);

            if ($due <= 0) {
                break;
            }

            $reserved = Money::toCents($payment->refunds()->whereNull('fee_invoice_id')
                ->whereIn('status', [RefundStatus::Requested, RefundStatus::Approved])->sum('amount'));
            $take = min($due, Money::toCents($payment->advance_amount) - $reserved);

            if ($take <= 0) {
                continue;
            }

            $allocation = PaymentAllocation::query()->firstOrNew(['payment_id' => $payment->id, 'fee_invoice_id' => $invoice->id]);
            $allocation->amount = Money::fromCents(Money::toCents($allocation->amount) + $take);
            $allocation->save();

            $payment->allocated_amount = Money::fromCents(Money::toCents($payment->allocated_amount) + $take);
            $payment->advance_amount = Money::fromCents(Money::toCents($payment->advance_amount) - $take);
            $payment->save();

            $invoice->paid_total = Money::fromCents(Money::toCents($invoice->paid_total) + $take);
            $this->settle($invoice);
            $applied += $take;
        }

        return $applied;
    }

    /** Item amount after discount; a fully discounted item attracts no fine. */
    private function base(FeeInvoiceItem $item): int
    {
        return Money::toCents($item->amount) - Money::toCents($item->discount);
    }

    private function fineOf(FineRule $rule, FeeInvoice $invoice, CarbonInterface $asOf): int
    {
        return FeeCalculator::fine(
            $rule->calc,
            Money::toCents($rule->amount),
            $rule->max_amount === null ? null : Money::toCents($rule->max_amount),
            FeeCalculator::daysLate($invoice->due_date, $asOf, $rule->grace_days),
        );
    }

    /**
     * @param  Collection<int, FeeInvoiceItem>  $items
     * @param  array<int, int>  $fines  item id => paisa
     */
    private function applyFines(FeeInvoice $invoice, Collection $items, array $fines): void
    {
        $alreadyPaid = Money::toCents($invoice->paid_total) - (Money::toCents($invoice->subtotal) - Money::toCents($invoice->discount_total));
        $missing = $alreadyPaid - array_sum($fines);

        if ($missing > 0 && $items->isNotEmpty()) {
            // Fine that has been paid for stays, on the item that carried it.
            $holder = $items->first(fn (FeeInvoiceItem $item): bool => Money::toCents($item->fine) > 0) ?? $items->firstOrFail();
            $fines[$holder->id] = ($fines[$holder->id] ?? 0) + $missing;
        }

        foreach ($items as $item) {
            $fine = $fines[$item->id] ?? 0;
            $item->fine = Money::fromCents($fine);
            $item->net = Money::fromCents($this->base($item) + $fine);
            $item->save();
        }

        $invoice->fine_total = Money::fromCents(array_sum($fines));
        $this->settle($invoice);
    }
}
