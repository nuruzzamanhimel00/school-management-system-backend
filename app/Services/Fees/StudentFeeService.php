<?php

namespace App\Services\Fees;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\DomainException;
use App\Models\FeeInvoice;
use App\Models\Payment;
use App\Models\Student;
use App\Models\StudentDiscount;
use App\Models\StudentEnrollment;
use App\Models\StudentFeeOverride;
use App\Support\ActivityLogger;
use App\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * A student's fee history, the list of dues, reminders, receipts and the headline figures.
 */
class StudentFeeService
{
    public function __construct(
        private readonly FeeNotifier $notifier,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @param  bool  $panel  the student/guardian view: no cancelled invoices or rejected payments
     * @return array{invoices: Collection<int, FeeInvoice>, payments: Collection<int, Payment>, summary: array<string, string>}
     */
    public function history(Student $student, bool $panel = false): array
    {
        $invoices = InvoiceService::listQuery()->where('student_id', $student->id)
            ->when($panel, fn (Builder $q) => $q->where('status', '!=', InvoiceStatus::Cancelled))
            ->orderByDesc('issue_date')->orderByDesc('id')->get();
        $payments = PaymentService::listQuery()->where('student_id', $student->id)
            ->when($panel, fn (Builder $q) => $q->where('status', '!=', PaymentStatus::Rejected))
            ->orderByDesc('payment_date')->orderByDesc('id')->get();

        $live = $invoices->filter(fn (FeeInvoice $i): bool => $i->status !== InvoiceStatus::Cancelled);
        $today = now()->toDateString();
        $sum = fn (iterable $rows, string $column): string => Money::fromCents(array_sum(array_map(
            fn (FeeInvoice|Payment $row): int => Money::toCents($row->getAttribute($column)),
            [...$rows],
        )));

        return [
            'invoices' => $invoices,
            'payments' => $payments,
            'summary' => [
                'billed' => $sum($live, 'subtotal'),
                'discount' => $sum($live, 'discount_total'),
                'fine' => $sum($live, 'fine_total'),
                'paid' => $sum($live, 'paid_total'),
                'due' => $sum($live, 'due_total'),
                'overdue' => $sum($live->filter(fn (FeeInvoice $i): bool => $i->due_date->toDateString() < $today), 'due_total'),
                'advance' => $sum($payments->where('status', PaymentStatus::Approved), 'advance_amount'),
                'pending' => $sum($payments->whereIn('status', [PaymentStatus::Pending, PaymentStatus::Verified]), 'amount'),
            ],
        ];
    }

    /**
     * @return Collection<int, StudentFeeOverride>
     */
    public function overrides(Student $student): Collection
    {
        return StudentFeeOverride::query()->with(['student', 'academicSession', 'feeType'])->where('student_id', $student->id)->latest('id')->get();
    }

    /**
     * @return Collection<int, StudentDiscount>
     */
    public function discounts(Student $student): Collection
    {
        return StudentDiscount::query()->with(['student', 'discount', 'academicSession', 'feeType', 'approver'])->where('student_id', $student->id)->latest('id')->get();
    }

    /** The enrollment shown next to a student's fees: the current one, else the latest. */
    public function enrollment(Student $student): ?StudentEnrollment
    {
        $enrollment = $student->currentEnrollment() ?? $student->enrollments()->first();
        $enrollment?->load(['schoolClass', 'section']);

        return $enrollment;
    }

    /**
     * One row per student who still owes money.
     *
     * @param  array<string, mixed>  $filters
     * @return array{0: LengthAwarePaginator<int, \stdClass>, 1: array{due: string, overdue: string}}
     */
    public function dues(array $filters, ?string $search, int $perPage): array
    {
        $today = now()->toDateString();
        $overdueSum = 'SUM(CASE WHEN due_date < ? THEN due_total ELSE 0 END)';

        $query = FeeInvoice::query()
            ->whereIn('status', [InvoiceStatus::Unpaid, InvoiceStatus::Partial])
            ->where('due_total', '>', 0);

        if (! empty($filters['academic_session_id'])) {
            $query->where('academic_session_id', $filters['academic_session_id']);
        }

        foreach (['school_class_id', 'section_id'] as $column) {
            if (! empty($filters[$column])) {
                $query->whereHas('enrollment', fn (Builder $q) => $q->where($column, $filters[$column]));
            }
        }

        if (filter_var($filters['overdue'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->whereDate('due_date', '<', $today);
        }

        if ($search !== null && $search !== '') {
            $query->whereHas('student', fn (Builder $s) => $s->where('name', 'like', "%$search%")->orWhere('name_bn', 'like', "%$search%")->orWhere('student_uid', 'like', "%$search%"));
        }

        $totals = (clone $query)->toBase()->selectRaw("COALESCE(SUM(due_total), 0) as due, COALESCE($overdueSum, 0) as overdue", [$today.' 00:00:00'])->first();

        $page = $query->toBase()
            ->groupBy('student_id')
            ->selectRaw("student_id, COUNT(*) as invoices, SUM(due_total) as due, $overdueSum as overdue, MIN(due_date) as oldest_due_date, MAX(student_enrollment_id) as enrollment_id", [$today.' 00:00:00'])
            ->orderBy('oldest_due_date')->orderBy('student_id')
            ->paginate($perPage);

        return [$page, ['due' => Money::fromCents(Money::toCents($totals->due ?? 0)), 'overdue' => Money::fromCents(Money::toCents($totals->overdue ?? 0))]];
    }

    /**
     * @param  array<int, int>  $studentIds
     * @return int e-mails queued
     */
    public function remind(array $studentIds): int
    {
        $owing = FeeInvoice::query()
            ->whereIn('student_id', $studentIds)
            ->whereIn('status', [InvoiceStatus::Unpaid, InvoiceStatus::Partial])
            ->where('due_total', '>', 0)
            ->pluck('student_id')->unique();

        $queued = 0;

        foreach (Student::query()->whereIn('id', $owing)->get() as $student) {
            $queued += $this->notifier->dueReminder($student);
        }

        $this->logger->log('fees', 'due_reminder', null, "Queued $queued due reminder e-mails", ['students' => $owing->count()]);

        return $queued;
    }

    /**
     * @return array<string, int|string>
     */
    public function summary(): array
    {
        $today = now()->toDateString();
        $approved = fn (): Builder => Payment::query()->where('status', PaymentStatus::Approved);
        $waiting = fn (): Builder => Payment::query()->whereIn('status', [PaymentStatus::Pending, PaymentStatus::Verified]);
        $open = fn (): Builder => FeeInvoice::query()->whereIn('status', [InvoiceStatus::Unpaid, InvoiceStatus::Partial]);
        $money = fn (mixed $value): string => Money::fromCents(Money::toCents((string) $value));

        return [
            'collected_today' => $money($approved()->whereDate('payment_date', $today)->sum('amount')),
            'collected_month' => $money($approved()->whereDate('payment_date', '>=', now()->startOfMonth()->toDateString())->whereDate('payment_date', '<=', $today)->sum('amount')),
            'pending_count' => $waiting()->count(),
            'pending_amount' => $money($waiting()->sum('amount')),
            'due_total' => $money($open()->sum('due_total')),
            'overdue_total' => $money($open()->whereDate('due_date', '<', $today)->sum('due_total')),
        ];
    }

    /**
     * Lines of an approved payment's receipt and what the student still owes.
     *
     * @return array{lines: list<array<string, mixed>>, balance_due: string, enrollment: StudentEnrollment|null}
     */
    public function receipt(Payment $payment): array
    {
        if ($payment->status !== PaymentStatus::Approved) {
            throw new DomainException(__('fees.payment_not_approved'), 'payment_not_approved');
        }

        $payment->loadMissing(['allocations.invoice.items', 'student']);
        $lines = [];

        foreach ($payment->allocations as $allocation) {
            $lines[] = [
                'invoice_no' => $allocation->invoice->invoice_no,
                'billing_month' => $allocation->invoice->billing_month,
                'description' => $allocation->invoice->items->pluck('description')->implode(', '),
                'amount' => $allocation->amount,
            ];
        }

        $enrollment = $payment->allocations->first()?->invoice->enrollment ?? $this->enrollment($payment->student);
        $enrollment?->loadMissing(['schoolClass', 'section']);

        return [
            'lines' => $lines,
            'balance_due' => Money::fromCents(Money::toCents((string) FeeInvoice::query()->where('student_id', $payment->student_id)
                ->whereIn('status', [InvoiceStatus::Unpaid, InvoiceStatus::Partial])->sum('due_total'))),
            'enrollment' => $enrollment,
        ];
    }
}
