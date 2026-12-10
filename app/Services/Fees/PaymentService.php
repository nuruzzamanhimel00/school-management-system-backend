<?php

namespace App\Services\Fees;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\DomainException;
use App\Models\FeeInvoice;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\User;
use App\Support\ActivityLogger;
use App\Support\Money;
use App\Support\NumberGenerator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Manually recorded money: pending → verified → approved (or rejected). Invoices only change on approval.
 */
class PaymentService
{
    public function __construct(
        private readonly InvoiceLedger $ledger,
        private readonly FeeNotifier $notifier,
        private readonly NumberGenerator $numbers,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @return Builder<Payment>
     */
    public static function listQuery(): Builder
    {
        return Payment::query()
            ->with(['student', 'receiver', 'verifier', 'approver', 'allocations.invoice'])
            ->withSum(['refunds as refunded_amount' => fn (Builder $q) => $q->where('status', 'paid')], 'amount');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Payment>
     */
    public function paginate(array $filters, ?string $search, int $perPage): LengthAwarePaginator
    {
        $query = self::listQuery();

        foreach (['status', 'method', 'student_id'] as $column) {
            if (! empty($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }

        if (! empty($filters['date_from'])) {
            $query->whereDate('payment_date', '>=', $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $query->whereDate('payment_date', '<=', $filters['date_to']);
        }

        if ($search !== null && $search !== '') {
            $query->where(fn (Builder $q) => $q->where('payment_no', 'like', "%$search%")
                ->orWhere('receipt_no', 'like', "%$search%")
                ->orWhere('transaction_ref', 'like', "%$search%")
                ->orWhereHas('student', fn (Builder $s) => $s->where('name', 'like', "%$search%")->orWhere('name_bn', 'like', "%$search%")->orWhere('student_uid', 'like', "%$search%")));
        }

        return $query->orderByDesc('payment_date')->orderByDesc('id')->paginate($perPage);
    }

    public function find(int $id): Payment
    {
        return self::listQuery()->findOrFail($id);
    }

    /**
     * Record money received. Without `allocations` the oldest dues are paid first; the rest is an advance.
     *
     * @param  array<string, mixed>  $data
     * @param  bool  $approveNow  verify and approve in the same step (the caller checks the permission)
     */
    public function create(array $data, User $actor, bool $approveNow = false, bool $notify = true): Payment
    {
        $payment = DB::transaction(function () use ($data, $actor, $approveNow, $notify): Payment {
            $studentId = (int) $data['student_id'];
            $date = Carbon::parse((string) $data['payment_date']);
            // Taking the number first also serialises payment entry, which makes the reference check safe.
            $number = $this->numbers->format('payment', 'PAY', (string) $date->year, 5);
            $this->ledger->lockStudent($studentId);

            $method = PaymentMethod::from((string) $data['method']);
            $reference = $method === PaymentMethod::Cash ? ($data['transaction_ref'] ?? null) : trim((string) $data['transaction_ref']);

            if ($method !== PaymentMethod::Cash && Payment::query()->where('method', $method)->where('transaction_ref', $reference)->where('status', '!=', PaymentStatus::Rejected)->exists()) {
                throw new DomainException(__('fees.duplicate_transaction'), 'duplicate_transaction', 422);
            }

            $amount = Money::toCents($data['amount']);
            $allocations = empty($data['allocations'])
                ? $this->oldestFirst($studentId, $amount, $date)
                : $this->chosen($studentId, $amount, $date, $data['allocations']);
            $allocated = array_sum($allocations);

            $payment = Payment::query()->create([
                'payment_no' => $number,
                'student_id' => $studentId,
                'payment_date' => $date->toDateString(),
                'amount' => Money::fromCents($amount),
                'allocated_amount' => Money::fromCents($allocated),
                'advance_amount' => Money::fromCents($amount - $allocated),
                'method' => $method,
                'transaction_ref' => $reference,
                'bank_name' => $data['bank_name'] ?? null,
                'note' => $data['note'] ?? null,
                'status' => PaymentStatus::Pending,
                'received_by' => $actor->id,
            ]);

            foreach ($allocations as $invoiceId => $cents) {
                PaymentAllocation::query()->create(['payment_id' => $payment->id, 'fee_invoice_id' => $invoiceId, 'amount' => Money::fromCents($cents)]);
            }

            $this->logger->log('fees', 'payment_recorded', $payment, "Recorded {$payment->payment_no}", ['amount' => $payment->amount, 'method' => $method->value]);

            if ($approveNow) {
                $this->markVerified($payment, $actor);
                $this->markApproved($payment, $actor, $notify);
            }

            return $payment;
        });

        return $this->find($payment->id);
    }

    public function verify(int $id, User $actor): Payment
    {
        $this->locked($id, [PaymentStatus::Pending], fn (Payment $payment) => $this->markVerified($payment, $actor));

        return $this->find($id);
    }

    public function approve(int $id, User $actor): Payment
    {
        $this->locked($id, [PaymentStatus::Verified], fn (Payment $payment) => $this->markApproved($payment, $actor));

        return $this->find($id);
    }

    public function reject(int $id, string $reason, User $actor): Payment
    {
        $this->locked($id, [PaymentStatus::Pending, PaymentStatus::Verified], function (Payment $payment) use ($reason, $actor): void {
            $payment->forceFill(['status' => PaymentStatus::Rejected, 'rejected_reason' => $reason])->save();
            $this->logger->log('fees', 'payment_rejected', $payment, "Rejected {$payment->payment_no}", ['reason' => $reason], $actor->id);
        });

        return $this->find($id);
    }

    private function markVerified(Payment $payment, User $actor): void
    {
        $payment->forceFill(['status' => PaymentStatus::Verified, 'verified_by' => $actor->id, 'verified_at' => now()])->save();
        $this->logger->log('fees', 'payment_verified', $payment, "Verified {$payment->payment_no}", [], $actor->id);
    }

    /**
     * Put the money on the invoices. What an invoice no longer needs (paid or cancelled meanwhile) stays
     * with the student as an advance.
     */
    private function markApproved(Payment $payment, User $actor, bool $notify = true): void
    {
        $allocated = 0;

        foreach ($payment->allocations()->get() as $allocation) {
            $invoice = FeeInvoice::query()->lockForUpdate()->findOrFail($allocation->fee_invoice_id);
            $apply = 0;

            if ($invoice->status !== InvoiceStatus::Cancelled) {
                $this->ledger->refreshFine($invoice, $payment->payment_date);
                $apply = min(Money::toCents($allocation->amount), Money::toCents($invoice->due_total));
            }

            if ($apply <= 0) {
                $allocation->delete();

                continue;
            }

            $allocation->forceFill(['amount' => Money::fromCents($apply)])->save();
            $invoice->paid_total = Money::fromCents(Money::toCents($invoice->paid_total) + $apply);
            $this->ledger->settle($invoice);
            $allocated += $apply;
        }

        $payment->forceFill([
            'status' => PaymentStatus::Approved,
            'receipt_no' => $this->numbers->format('receipt', 'RCT', (string) now()->year, 5),
            'allocated_amount' => Money::fromCents($allocated),
            'advance_amount' => Money::fromCents(Money::toCents($payment->amount) - $allocated),
            'approved_by' => $actor->id,
            'approved_at' => now(),
        ])->save();

        $this->logger->log('fees', 'payment_approved', $payment, "Approved {$payment->payment_no}", ['receipt_no' => $payment->receipt_no], $actor->id);

        if ($notify) {
            $this->notifier->paymentApproved($payment);
        }
    }

    /**
     * @return array<int, int> invoice id => paisa
     */
    private function oldestFirst(int $studentId, int $amount, Carbon $date): array
    {
        $allocations = [];
        $invoices = InvoiceService::listQuery()->where('student_id', $studentId)
            ->whereIn('status', [InvoiceStatus::Unpaid, InvoiceStatus::Partial])
            ->orderBy('due_date')->orderBy('id')->get();

        foreach ($invoices as $invoice) {
            if ($amount <= 0) {
                break;
            }

            $this->ledger->refreshFine($invoice, $date);
            $take = min($amount, $this->open($invoice));

            if ($take > 0) {
                $allocations[$invoice->id] = $take;
                $amount -= $take;
            }
        }

        return $allocations;
    }

    /**
     * @param  array<int, array{fee_invoice_id: int|string, amount: int|float|string}>  $chosen
     * @return array<int, int> invoice id => paisa
     */
    private function chosen(int $studentId, int $amount, Carbon $date, array $chosen): array
    {
        $allocations = [];

        foreach ($chosen as $row) {
            $cents = Money::toCents($row['amount']);

            if ($cents <= 0) {
                continue;
            }

            $invoice = InvoiceService::listQuery()->where('student_id', $studentId)->whereKey((int) $row['fee_invoice_id'])->first();

            if ($invoice === null || $invoice->status === InvoiceStatus::Cancelled) {
                throw new DomainException(__('fees.invoice_not_payable'), 'invoice_not_payable', 422);
            }

            $this->ledger->refreshFine($invoice, $date);

            if ($cents > $this->open($invoice)) {
                throw new DomainException(__('fees.allocation_too_high', ['invoice' => $invoice->invoice_no]), 'allocation_too_high', 422);
            }

            $allocations[$invoice->id] = $cents;
        }

        if (array_sum($allocations) > $amount) {
            throw new DomainException(__('fees.allocation_exceeds_amount'), 'allocation_exceeds_amount', 422);
        }

        return $allocations;
    }

    /** Due that no other waiting payment has claimed yet. */
    private function open(FeeInvoice $invoice): int
    {
        return max(0, Money::toCents($invoice->due_total) - Money::toCents($invoice->getAttribute('pending_total')));
    }

    /**
     * @param  list<PaymentStatus>  $from
     * @param  callable(Payment): void  $change
     */
    private function locked(int $id, array $from, callable $change): void
    {
        $studentId = (int) Payment::query()->findOrFail($id)->student_id;

        DB::transaction(function () use ($id, $studentId, $from, $change): void {
            $this->ledger->lockStudent($studentId);
            $payment = Payment::query()->lockForUpdate()->findOrFail($id);

            if (! in_array($payment->status, $from, true)) {
                throw new DomainException(__('fees.payment_wrong_status'), 'payment_wrong_status');
            }

            $change($payment);
        });
    }
}
