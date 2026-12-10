<?php

namespace App\Services\Salary;

use App\Enums\SalarySheetStatus;
use App\Exceptions\DomainException;
use App\Models\SalaryPayment;
use App\Models\SalarySheet;
use App\Models\User;
use App\Services\Finance\ExpenseService;
use App\Support\ActivityLogger;
use App\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class SalaryPaymentService
{
    public function __construct(
        private readonly ExpenseService $expenses,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, SalaryPayment>
     */
    public function paginate(array $filters, ?string $search, int $perPage): LengthAwarePaginator
    {
        return $this->query($filters, $search)->with(['sheet.teacher.user', 'payer'])
            ->orderByDesc('payment_date')->orderByDesc('id')->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function total(array $filters, ?string $search): string
    {
        return Money::fromCents(Money::toCents((string) $this->query($filters, $search)->sum('amount')));
    }

    /**
     * Record money paid against an approved sheet; it is also written to the expenses.
     *
     * @param  array{amount: int|float|string, payment_date: string, method: string, reference?: string|null}  $data
     */
    public function pay(int $sheetId, array $data, User $actor): SalaryPayment
    {
        $payment = DB::transaction(function () use ($sheetId, $data, $actor): SalaryPayment {
            $sheet = SalarySheet::query()->lockForUpdate()->findOrFail($sheetId);

            if ($sheet->status !== SalarySheetStatus::Approved) {
                throw new DomainException(__('salary.not_approved'), 'salary_not_approved');
            }

            $amount = Money::toCents($data['amount']);

            if ($amount > $sheet->dueCents()) {
                throw new DomainException(__('salary.overpaid'), 'salary_overpaid', 422);
            }

            $payment = SalaryPayment::query()->create([
                'salary_sheet_id' => $sheet->id,
                'amount' => Money::fromCents($amount),
                'payment_date' => $data['payment_date'],
                'method' => $data['method'],
                'reference' => $data['reference'] ?? null,
                'paid_by' => $actor->id,
            ]);

            $sheet->paid_total = Money::fromCents(Money::toCents($sheet->paid_total) + $amount);

            if ($sheet->dueCents() === 0) {
                $sheet->status = SalarySheetStatus::Paid;
            }

            $sheet->save();
            $payment->load('sheet.teacher.user');
            $this->expenses->recordSalaryPayment($payment, $actor);

            return $payment;
        });

        $this->logger->log('salary', 'paid', $payment, "Recorded salary payment #{$payment->id}", ['amount' => $payment->amount]);

        return $payment;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<SalaryPayment>
     */
    private function query(array $filters, ?string $search): Builder
    {
        return SalaryPayment::query()
            ->when($filters['method'] ?? null, fn (Builder $q, mixed $value) => $q->where('method', $value))
            ->when($filters['month'] ?? null, fn (Builder $q, mixed $value) => $q->whereHas('sheet', fn (Builder $sheet) => $sheet->where('month', $value)))
            ->when($filters['teacher_id'] ?? null, fn (Builder $q, mixed $value) => $q->whereHas('sheet', fn (Builder $sheet) => $sheet->where('teacher_id', $value)))
            ->when($search, fn (Builder $q, string $term) => $q->whereHas('sheet.teacher', fn (Builder $teacher) => TeacherSearch::apply($teacher, $term)));
    }
}
