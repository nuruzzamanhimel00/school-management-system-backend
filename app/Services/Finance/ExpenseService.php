<?php

namespace App\Services\Finance;

use App\Enums\ExpenseCategory;
use App\Exceptions\DomainException;
use App\Models\Expense;
use App\Models\SalaryPayment;
use App\Models\User;
use App\Support\ActivityLogger;
use App\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Minimal expense entry. Salary payments write their own rows, which stay read only.
 */
class ExpenseService
{
    public function __construct(private readonly ActivityLogger $logger) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Expense>
     */
    public function paginate(array $filters, ?string $search, int $perPage): LengthAwarePaginator
    {
        return $this->query($filters, $search)->with('creator')->orderByDesc('expense_date')->orderByDesc('id')->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function total(array $filters, ?string $search): string
    {
        return Money::fromCents(Money::toCents((string) $this->query($filters, $search)->sum('amount')));
    }

    public function find(int $id): Expense
    {
        return Expense::query()->with('creator')->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Expense
    {
        $expense = Expense::query()->create($data + ['created_by' => $actor->id]);

        $this->logger->log('finance', 'expense_created', $expense, "Recorded expense #{$expense->id}");

        return $this->find($expense->id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Expense $expense, array $data): Expense
    {
        $this->assertManual($expense);

        $expense->fill($data)->save();

        $this->logger->log('finance', 'expense_updated', $expense, "Updated expense #{$expense->id}", ['fields' => array_keys($data)]);

        return $this->find($expense->id);
    }

    public function delete(Expense $expense): void
    {
        $this->assertManual($expense);

        $expense->delete();

        $this->logger->log('finance', 'expense_deleted', $expense, "Deleted expense #{$expense->id}");
    }

    public function recordSalaryPayment(SalaryPayment $payment, User $actor): Expense
    {
        $sheet = $payment->sheet;

        return Expense::query()->create([
            'title' => __('salary.expense_title', ['month' => $sheet->month, 'name' => $sheet->teacher->user->name, 'id' => $sheet->teacher->employee_id], 'en'),
            'category' => ExpenseCategory::Salary,
            'amount' => $payment->amount,
            'expense_date' => $payment->payment_date,
            'method' => $payment->method,
            'reference' => $payment->reference,
            'source_type' => Expense::SOURCE_SALARY,
            'source_id' => $payment->id,
            'created_by' => $actor->id,
        ]);
    }

    private function assertManual(Expense $expense): void
    {
        if ($expense->source_type !== null) {
            throw new DomainException(__('salary.expense_locked'), 'expense_locked');
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Expense>
     */
    private function query(array $filters, ?string $search): Builder
    {
        return Expense::query()
            ->when($filters['category'] ?? null, fn (Builder $q, mixed $value) => $q->where('category', $value))
            ->when($filters['method'] ?? null, fn (Builder $q, mixed $value) => $q->where('method', $value))
            ->when($filters['date_from'] ?? null, fn (Builder $q, mixed $value) => $q->whereDate('expense_date', '>=', $value))
            ->when($filters['date_to'] ?? null, fn (Builder $q, mixed $value) => $q->whereDate('expense_date', '<=', $value))
            ->when($search, fn (Builder $q, string $term) => $q->where(fn (Builder $inner) => $inner
                ->where('title', 'like', "%$term%")->orWhere('reference', 'like', "%$term%")->orWhere('note', 'like', "%$term%")));
    }
}
