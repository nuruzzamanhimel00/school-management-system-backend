<?php

namespace App\Services\Fees;

use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Exceptions\DomainException;
use App\Models\FeeInvoice;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Support\ActivityLogger;
use App\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Money given back: requested → approved → paid (or rejected). Only paying it changes the invoice.
 */
class RefundService
{
    private const WITH = ['payment.student', 'invoice', 'requester', 'approver'];

    public function __construct(
        private readonly InvoiceLedger $ledger,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Refund>
     */
    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        $query = Refund::query()->with(self::WITH);

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['student_id'])) {
            $query->whereHas('payment', fn (Builder $q) => $q->where('student_id', $filters['student_id']));
        }

        return $query->latest('id')->paginate($perPage);
    }

    public function find(int $id): Refund
    {
        return Refund::query()->with(self::WITH)->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function request(array $data, User $actor): Refund
    {
        $paymentId = (int) $data['payment_id'];

        $refund = $this->locked($paymentId, function (Payment $payment) use ($data, $actor): Refund {
            if ($payment->status !== PaymentStatus::Approved) {
                throw new DomainException(__('fees.payment_not_approved'), 'payment_not_approved');
            }

            $invoiceId = empty($data['fee_invoice_id']) ? null : (int) $data['fee_invoice_id'];
            $amount = Money::toCents($data['amount']);
            $this->assertRefundable($payment, $invoiceId, $amount);

            return Refund::query()->create([
                'payment_id' => $payment->id,
                'fee_invoice_id' => $invoiceId,
                'amount' => Money::fromCents($amount),
                'reason' => $data['reason'],
                'status' => RefundStatus::Requested,
                'requested_by' => $actor->id,
            ]);
        });

        $this->logger->log('fees', 'refund_requested', $refund, "Refund requested for payment #{$paymentId}", ['amount' => $refund->amount]);

        return $this->find($refund->id);
    }

    public function approve(int $id, User $actor): Refund
    {
        $this->change($id, [RefundStatus::Requested], function (Refund $refund) use ($actor): void {
            $refund->forceFill(['status' => RefundStatus::Approved, 'approved_by' => $actor->id])->save();
        }, 'refund_approved');

        return $this->find($id);
    }

    public function reject(int $id, string $reason): Refund
    {
        $this->change($id, [RefundStatus::Requested, RefundStatus::Approved], function (Refund $refund) use ($reason): void {
            $refund->forceFill(['status' => RefundStatus::Rejected, 'rejected_reason' => $reason, 'approved_by' => null])->save();
        }, 'refund_rejected');

        return $this->find($id);
    }

    /** The money left the school: give the invoice its due back (or reduce the advance). */
    public function pay(int $id, ?string $refundedAt): Refund
    {
        $this->change($id, [RefundStatus::Approved], function (Refund $refund, Payment $payment) use ($refundedAt): void {
            $amount = Money::toCents($refund->amount);
            $this->assertRefundable($payment, $refund->fee_invoice_id, $amount, $refund->id);

            if ($refund->fee_invoice_id === null) {
                $payment->advance_amount = Money::fromCents(Money::toCents($payment->advance_amount) - $amount);
            } else {
                $allocation = $payment->allocations()->where('fee_invoice_id', $refund->fee_invoice_id)->firstOrFail();
                $left = Money::toCents($allocation->amount) - $amount;
                $left > 0 ? $allocation->forceFill(['amount' => Money::fromCents($left)])->save() : $allocation->delete();
                $payment->allocated_amount = Money::fromCents(Money::toCents($payment->allocated_amount) - $amount);

                $invoice = FeeInvoice::query()->lockForUpdate()->findOrFail($refund->fee_invoice_id);
                $invoice->paid_total = Money::fromCents(Money::toCents($invoice->paid_total) - $amount);
                $this->ledger->settle($invoice);
                $this->ledger->refreshFine($invoice, now());
            }

            $payment->save();
            $refund->forceFill([
                'status' => RefundStatus::Paid,
                'refunded_at' => $refundedAt === null ? now() : Carbon::parse($refundedAt),
            ])->save();
        }, 'refund_paid');

        return $this->find($id);
    }

    /**
     * What is left of this payment on the invoice (or as advance), minus what other open requests claim.
     */
    private function assertRefundable(Payment $payment, ?int $invoiceId, int $amount, ?int $except = null): void
    {
        $held = $invoiceId === null
            ? Money::toCents($payment->advance_amount)
            : Money::toCents($payment->allocations()->where('fee_invoice_id', $invoiceId)->sum('amount'));

        $claimed = Money::toCents($payment->refunds()
            ->whereIn('status', [RefundStatus::Requested, RefundStatus::Approved])
            ->where('fee_invoice_id', $invoiceId)
            ->when($except !== null, fn (Builder $q) => $q->whereKeyNot($except))
            ->sum('amount'));

        if ($amount > $held - $claimed) {
            throw new DomainException(__('fees.refund_too_high', ['amount' => Money::fromCents(max(0, $held - $claimed))]), 'refund_too_high', 422);
        }
    }

    /**
     * @template T
     *
     * @param  callable(Payment): T  $work
     * @return T
     */
    private function locked(int $paymentId, callable $work): mixed
    {
        $studentId = (int) Payment::query()->findOrFail($paymentId)->student_id;

        return DB::transaction(function () use ($paymentId, $studentId, $work): mixed {
            $this->ledger->lockStudent($studentId);

            return $work(Payment::query()->lockForUpdate()->findOrFail($paymentId));
        });
    }

    /**
     * @param  list<RefundStatus>  $from
     * @param  callable(Refund, Payment): void  $change
     */
    private function change(int $id, array $from, callable $change, string $action): void
    {
        $paymentId = (int) Refund::query()->findOrFail($id)->payment_id;

        $this->locked($paymentId, function (Payment $payment) use ($id, $from, $change, $action): void {
            $refund = Refund::query()->lockForUpdate()->findOrFail($id);

            if (! in_array($refund->status, $from, true)) {
                throw new DomainException(__('fees.refund_wrong_status'), 'refund_wrong_status');
            }

            $change($refund, $payment);
            $this->logger->log('fees', $action, $refund, "Refund #{$refund->id}: {$action}", ['amount' => $refund->amount]);
        });
    }
}
