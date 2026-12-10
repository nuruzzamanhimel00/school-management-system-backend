<?php

namespace App\Services\Fees;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\DomainException;
use App\Models\FeeInvoice;
use App\Models\PaymentAllocation;
use App\Support\ActivityLogger;
use App\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class InvoiceService
{
    public function __construct(
        private readonly InvoiceLedger $ledger,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * Invoices with everything an InvoiceBrief needs, including money waiting for approval.
     *
     * @return Builder<FeeInvoice>
     */
    public static function listQuery(): Builder
    {
        return FeeInvoice::query()
            ->with(['student', 'enrollment.schoolClass', 'enrollment.section', 'academicSession'])
            ->withSum(['allocations as pending_total' => fn (Builder $q) => $q->whereHas('payment', fn (Builder $p) => $p->whereIn('status', [PaymentStatus::Pending, PaymentStatus::Verified]))], 'amount');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, FeeInvoice>
     */
    public function paginate(array $filters, ?string $search, int $perPage): LengthAwarePaginator
    {
        $query = self::listQuery();

        foreach (['academic_session_id', 'student_id', 'status', 'billing_month'] as $column) {
            if (! empty($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }

        foreach (['school_class_id', 'section_id'] as $column) {
            if (! empty($filters[$column])) {
                $query->whereHas('enrollment', fn (Builder $q) => $q->where($column, $filters[$column]));
            }
        }

        if (filter_var($filters['overdue'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->whereIn('status', [InvoiceStatus::Unpaid, InvoiceStatus::Partial])->whereDate('due_date', '<', now()->toDateString());
        }

        if ($search !== null && $search !== '') {
            $query->where(fn (Builder $q) => $q->where('invoice_no', 'like', "%$search%")
                ->orWhereHas('student', fn (Builder $s) => $s->where('name', 'like', "%$search%")->orWhere('name_bn', 'like', "%$search%")->orWhere('student_uid', 'like', "%$search%")));
        }

        return $query->orderByDesc('issue_date')->orderByDesc('id')->paginate($perPage);
    }

    /** One invoice with its items and the payments recorded against it. */
    public function find(int $id): FeeInvoice
    {
        return self::listQuery()->with(['items.feeType', 'allocations.payment'])->findOrFail($id);
    }

    public function cancel(int $id, string $reason): FeeInvoice
    {
        $invoice = $this->locked($id, function (FeeInvoice $invoice) use ($reason): void {
            $recorded = PaymentAllocation::query()->where('fee_invoice_id', $invoice->id)
                ->whereHas('payment', fn (Builder $q) => $q->where('status', '!=', PaymentStatus::Rejected))->exists();

            if ($recorded || Money::toCents($invoice->paid_total) > 0) {
                throw new DomainException(__('fees.invoice_has_payments'), 'invoice_has_payments');
            }

            $invoice->status = InvoiceStatus::Cancelled;
            $invoice->cancel_reason = $reason;
            $this->ledger->settle($invoice);
        });

        $this->logger->log('fees', 'invoice_cancelled', $invoice, "Cancelled {$invoice->invoice_no}", ['reason' => $reason]);

        return $this->find($id);
    }

    public function waiveFine(int $id, string $reason): FeeInvoice
    {
        $removed = 0;
        $invoice = $this->locked($id, function (FeeInvoice $invoice) use (&$removed): void {
            $removed = Money::toCents($invoice->fine_total);
            $this->ledger->waiveFine($invoice);
            $removed -= Money::toCents($invoice->fine_total);
        });

        $this->logger->log('fees', 'fine_waived', $invoice, "Waived the fine of {$invoice->invoice_no}", ['reason' => $reason, 'amount' => Money::fromCents($removed)]);

        return $this->find($id);
    }

    /**
     * Run a change on a live invoice while its student is locked.
     *
     * @param  callable(FeeInvoice): void  $change
     */
    private function locked(int $id, callable $change): FeeInvoice
    {
        $studentId = (int) FeeInvoice::query()->findOrFail($id)->student_id;

        return DB::transaction(function () use ($id, $studentId, $change): FeeInvoice {
            $this->ledger->lockStudent($studentId);
            $invoice = FeeInvoice::query()->lockForUpdate()->findOrFail($id);

            if ($invoice->status === InvoiceStatus::Cancelled) {
                throw new DomainException(__('fees.invoice_cancelled'), 'invoice_cancelled');
            }

            $change($invoice);

            return $invoice;
        });
    }
}
