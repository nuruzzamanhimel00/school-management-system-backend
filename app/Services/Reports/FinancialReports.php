<?php

namespace App\Services\Reports;

use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Services\Fees\StudentFeeService;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class FinancialReports extends ReportGroup
{
    public function __construct(private readonly StudentFeeService $fees) {}

    public function definitions(): array
    {
        $methods = [];

        foreach (PaymentMethod::cases() as $method) {
            $methods[$method->value] = 'fees.method.'.$method->value;
        }

        return [
            new ReportDefinition('financial', 'collection', [
                new ReportFilter('from', 'date', required: true),
                new ReportFilter('to', 'date', required: true),
                new ReportFilter('method', 'select', options: $methods),
            ], $this->collection(...)),
            new ReportDefinition('financial', 'dues', [
                new ReportFilter('academic_session_id', 'session'),
                new ReportFilter('school_class_id', 'class'),
            ], $this->dues(...)),
            new ReportDefinition('financial', 'income', [new ReportFilter('year', 'year', required: true)], $this->income(...)),
            new ReportDefinition('financial', 'expense', [new ReportFilter('year', 'year', required: true)], $this->expense(...)),
        ];
    }

    /**
     * Approved payments received in the period.
     *
     * @param  array<string, mixed>  $filters
     * @return array{columns: list<array{key: string, label: string, type: string}>, rows: list<array<string, string|int|float|null>>, summary: list<array{label: string, value: string|int|float, type: string}>}
     */
    private function collection(array $filters): array
    {
        $payments = Payment::query()
            ->where('status', PaymentStatus::Approved)
            ->whereDate('payment_date', '>=', $filters['from'])
            ->whereDate('payment_date', '<=', $filters['to'])
            ->when(isset($filters['method']), fn (Builder $q) => $q->where('method', $filters['method']))
            ->orderBy('payment_date')->orderBy('id')
            ->get();

        $students = Student::query()->withTrashed()->whereKey($payments->pluck('student_id')->unique())->get()->keyBy('id');
        $rows = [];
        $total = 0;
        $byMethod = [];

        foreach ($payments as $payment) {
            $student = $students->get($payment->student_id);
            $cents = Money::toCents($payment->amount);
            $total += $cents;
            $byMethod[$payment->method->value] = ($byMethod[$payment->method->value] ?? 0) + $cents;

            $rows[] = [
                'date' => $payment->payment_date->toDateString(),
                'receipt_no' => $payment->receipt_no,
                'student_uid' => $student?->student_uid,
                'name' => $student === null ? null : $this->localized($student->name, $student->name_bn),
                'method' => __('fees.method.'.$payment->method->value),
                'amount' => Money::fromCents($cents),
            ];
        }

        $summary = [$this->total('payments', $payments->count())];

        foreach ($byMethod as $method => $cents) {
            $summary[] = ['label' => __('fees.method.'.$method), 'value' => Money::fromCents($cents), 'type' => 'money'];
        }

        $summary[] = $this->total('total_collected', Money::fromCents($total), 'money');

        return [
            'columns' => [
                $this->column('date'), $this->column('receipt_no'), $this->column('student_uid'),
                $this->column('name'), $this->column('method'), $this->column('amount', 'money'),
            ],
            'rows' => $rows,
            'summary' => $summary,
        ];
    }

    /**
     * Students with unpaid invoices, oldest due date first.
     *
     * @param  array<string, mixed>  $filters
     * @return array{columns: list<array{key: string, label: string, type: string}>, rows: list<array<string, string|int|float|null>>, summary: list<array{label: string, value: string|int|float, type: string}>}
     */
    private function dues(array $filters): array
    {
        [$page, $totals] = $this->fees->dues($filters, null, 100000);

        $items = collect($page->items());
        $students = Student::query()->withTrashed()->whereKey($items->pluck('student_id'))->get()->keyBy('id');
        $enrollments = StudentEnrollment::query()->with(['schoolClass', 'section'])->whereKey($items->pluck('enrollment_id'))->get()->keyBy('id');
        $rows = [];

        foreach ($items as $item) {
            $student = $students->get($item->student_id);
            $enrollment = $enrollments->get($item->enrollment_id);

            $rows[] = [
                'student_uid' => $student?->student_uid,
                'name' => $student === null ? null : $this->localized($student->name, $student->name_bn),
                'class' => $enrollment === null ? null : $this->localized($enrollment->schoolClass->name, $enrollment->schoolClass->name_bn),
                'section' => $enrollment?->section->name,
                'roll_no' => $enrollment?->roll_no,
                'invoices' => (int) $item->invoices,
                'oldest_due_date' => substr((string) $item->oldest_due_date, 0, 10),
                'overdue' => Money::fromCents(Money::toCents($item->overdue)),
                'due' => Money::fromCents(Money::toCents($item->due)),
            ];
        }

        return [
            'columns' => [
                $this->column('student_uid'), $this->column('name'), $this->column('class'), $this->column('section'), $this->column('roll_no', 'int'),
                $this->column('invoices', 'int'), $this->column('oldest_due_date'), $this->column('overdue', 'money'), $this->column('due', 'money'),
            ],
            'rows' => $rows,
            'summary' => [
                $this->total('students', count($rows)),
                $this->total('total_overdue', $totals['overdue'], 'money'),
                $this->total('total_due', $totals['due'], 'money'),
            ],
        ];
    }

    /**
     * Monthly income: approved payments minus paid refunds.
     *
     * @param  array<string, mixed>  $filters
     * @return array{columns: list<array{key: string, label: string, type: string}>, rows: list<array<string, string|int|float|null>>, summary: list<array{label: string, value: string|int|float, type: string}>}
     */
    private function income(array $filters): array
    {
        $year = (int) $filters['year'];
        [$from, $to] = ["$year-01-01", "$year-12-31"];
        $received = array_fill(1, 12, 0);
        $refunded = array_fill(1, 12, 0);

        $payments = Payment::query()->where('status', PaymentStatus::Approved)
            ->whereDate('payment_date', '>=', $from)->whereDate('payment_date', '<=', $to)
            ->get(['id', 'payment_date', 'amount']);

        foreach ($payments as $payment) {
            $received[$payment->payment_date->month] += Money::toCents($payment->amount);
        }

        $refunds = Refund::query()->where('status', RefundStatus::Paid)
            ->whereDate('refunded_at', '>=', $from)->whereDate('refunded_at', '<=', $to)
            ->get(['id', 'refunded_at', 'amount']);

        foreach ($refunds as $refund) {
            $refunded[Carbon::parse($refund->refunded_at)->month] += Money::toCents($refund->amount);
        }

        $rows = [];

        foreach (range(1, 12) as $month) {
            $rows[] = [
                'month' => $this->monthName($year, $month),
                'payments' => Money::fromCents($received[$month]),
                'refunds' => Money::fromCents($refunded[$month]),
                'net' => Money::fromCents($received[$month] - $refunded[$month]),
            ];
        }

        return [
            'columns' => [$this->column('month'), $this->column('payments', 'money'), $this->column('refunds', 'money'), $this->column('net', 'money')],
            'rows' => $rows,
            'summary' => [
                $this->total('total_collected', Money::fromCents((int) array_sum($received)), 'money'),
                $this->total('total_refunded', Money::fromCents((int) array_sum($refunded)), 'money'),
                $this->total('net_income', Money::fromCents((int) (array_sum($received) - array_sum($refunded))), 'money'),
            ],
        ];
    }

    /**
     * Monthly expense by category.
     *
     * @param  array<string, mixed>  $filters
     * @return array{columns: list<array{key: string, label: string, type: string}>, rows: list<array<string, string|int|float|null>>, summary: list<array{label: string, value: string|int|float, type: string}>}
     */
    private function expense(array $filters): array
    {
        $year = (int) $filters['year'];
        $cents = [];

        $expenses = Expense::query()
            ->whereDate('expense_date', '>=', "$year-01-01")->whereDate('expense_date', '<=', "$year-12-31")
            ->get(['id', 'category', 'amount', 'expense_date']);

        foreach ($expenses as $expense) {
            $month = $expense->expense_date->month;
            $category = $expense->category->value;
            $cents[$month][$category] = ($cents[$month][$category] ?? 0) + Money::toCents($expense->amount);
        }

        $rows = [];
        $total = 0;

        foreach (range(1, 12) as $month) {
            $row = ['month' => $this->monthName($year, $month)];

            foreach (ExpenseCategory::cases() as $category) {
                $row[$category->value] = Money::fromCents($cents[$month][$category->value] ?? 0);
            }

            $sum = (int) array_sum($cents[$month] ?? []);
            $total += $sum;
            $rows[] = $row + ['total' => Money::fromCents($sum)];
        }

        $categories = array_map(fn (ExpenseCategory $c): array => [
            'key' => $c->value,
            'label' => __('reports.values.expense_category.'.$c->value),
            'type' => 'money',
        ], ExpenseCategory::cases());

        return [
            'columns' => [$this->column('month'), ...$categories, $this->column('total', 'money')],
            'rows' => $rows,
            'summary' => [$this->total('total_expense', Money::fromCents($total), 'money')],
        ];
    }

    private function monthName(int $year, int $month): string
    {
        return Carbon::parse(sprintf('%d-%02d-01', $year, $month))->translatedFormat('F');
    }
}
