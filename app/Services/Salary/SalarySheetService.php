<?php

namespace App\Services\Salary;

use App\Enums\EmploymentStatus;
use App\Enums\SalaryAdjustmentType;
use App\Enums\SalarySheetStatus;
use App\Exceptions\DomainException;
use App\Models\SalaryAdjustment;
use App\Models\SalarySheet;
use App\Models\Teacher;
use App\Models\User;
use App\Support\ActivityLogger;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Monthly salary sheets: generated → approved → paid, or cancelled. Approved and paid sheets never change.
 */
class SalarySheetService
{
    private const WITH = ['teacher.user', 'approver'];

    public function __construct(
        private readonly SalaryStructureService $structures,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, SalarySheet>
     */
    public function paginate(array $filters, ?string $search, int $perPage): LengthAwarePaginator
    {
        return $this->query($filters, $search)->with(self::WITH)
            ->orderByDesc('month')
            ->orderBy(Teacher::query()->withTrashed()->select('employee_id')->whereColumn('teachers.id', 'salary_sheets.teacher_id'))
            ->orderBy('id')
            ->paginate($perPage);
    }

    /**
     * Totals of the filtered list; cancelled sheets owe nothing and are left out.
     *
     * @param  array<string, mixed>  $filters
     * @return array{net: string, paid: string, due: string}
     */
    public function totals(array $filters, ?string $search): array
    {
        $query = $this->query($filters, $search)->where('status', '!=', SalarySheetStatus::Cancelled->value);
        $net = Money::toCents((string) (clone $query)->sum('net'));
        $paid = Money::toCents((string) $query->sum('paid_total'));

        return ['net' => Money::fromCents($net), 'paid' => Money::fromCents($paid), 'due' => Money::fromCents(max(0, $net - $paid))];
    }

    public function find(int $id): SalarySheet
    {
        return SalarySheet::query()->with(self::WITH)->findOrFail($id);
    }

    /**
     * @param  list<int>|null  $teacherIds  all serving teachers when null or empty
     * @return array{created: int, updated: int, skipped: list<array{teacher: Teacher, reason: string}>}
     */
    public function generate(string $month, ?array $teacherIds): array
    {
        $result = DB::transaction(function () use ($month, $teacherIds): array {
            $query = Teacher::query()->with('user')->orderBy('employee_id');

            if ($teacherIds !== null && $teacherIds !== []) {
                $query->whereIn('id', $teacherIds);
            } else {
                $query->whereIn('employment_status', [EmploymentStatus::Active->value, EmploymentStatus::OnLeave->value]);
            }

            $teachers = $query->get();
            $ids = array_values($teachers->map(fn (Teacher $teacher): int => $teacher->id)->all());
            $structures = $this->structures->inForce($ids, $month);
            $sheets = SalarySheet::query()->where('month', $month)->whereIn('teacher_id', $ids)->lockForUpdate()->get()->keyBy('teacher_id');
            $adjustments = SalaryAdjustment::query()->where('month', $month)->whereIn('teacher_id', $ids)->get()->groupBy('teacher_id');

            $created = 0;
            $updated = 0;
            $skipped = [];

            foreach ($teachers as $teacher) {
                $sheet = $sheets->get($teacher->id);

                if ($sheet !== null && $this->isLocked($sheet)) {
                    $skipped[] = ['teacher' => $teacher, 'reason' => 'locked'];

                    continue;
                }

                $structure = $structures->get($teacher->id);

                if ($structure === null) {
                    $skipped[] = ['teacher' => $teacher, 'reason' => 'no_structure'];

                    continue;
                }

                if ($sheet === null) {
                    $created++;
                    $sheet = new SalarySheet(['teacher_id' => $teacher->id, 'month' => $month]);
                } else {
                    $updated++;
                }

                $sheet->fill([
                    'basic' => $structure->basic_salary,
                    'house_rent' => $structure->house_rent,
                    'medical' => $structure->medical_allowance,
                    'other_allowance' => $structure->other_allowance,
                    'paid_total' => 0,
                    'status' => SalarySheetStatus::Generated,
                    'approved_by' => null,
                    'approved_at' => null,
                ]);
                $this->applyAdjustments($sheet, collect($adjustments->get($teacher->id)?->all() ?? []));
                $sheet->save();
            }

            return ['created' => $created, 'updated' => $updated, 'skipped' => $skipped];
        });

        $this->logger->log('salary', 'sheets_generated', null, "Generated salary sheets for $month", ['created' => $result['created'], 'updated' => $result['updated']]);

        return $result;
    }

    /**
     * @param  list<int>  $ids  sheets that are not `generated` are left alone
     */
    public function approve(array $ids, User $actor): int
    {
        $count = DB::transaction(function () use ($ids, $actor): int {
            $sheets = SalarySheet::query()->whereIn('id', $ids)->where('status', SalarySheetStatus::Generated->value)->lockForUpdate()->get();

            if ($sheets->isEmpty()) {
                throw new DomainException(__('salary.wrong_status'), 'salary_wrong_status');
            }

            foreach ($sheets as $sheet) {
                $sheet->fill(['status' => SalarySheetStatus::Approved, 'approved_by' => $actor->id, 'approved_at' => now()])->save();
            }

            return $sheets->count();
        });

        $this->logger->log('salary', 'sheets_approved', null, "Approved $count salary sheet(s)", ['ids' => $ids]);

        return $count;
    }

    public function cancel(int $id, bool $mayCancelApproved): SalarySheet
    {
        $sheet = DB::transaction(function () use ($id, $mayCancelApproved): SalarySheet {
            $sheet = SalarySheet::query()->lockForUpdate()->findOrFail($id);

            if ($sheet->payments()->exists()) {
                throw new DomainException(__('salary.has_payments'), 'salary_has_payments');
            }

            if ($sheet->status === SalarySheetStatus::Cancelled) {
                throw new DomainException(__('salary.wrong_status'), 'salary_wrong_status');
            }

            if ($sheet->status !== SalarySheetStatus::Generated && ! $mayCancelApproved) {
                throw new AuthorizationException;
            }

            $sheet->fill(['status' => SalarySheetStatus::Cancelled, 'approved_by' => null, 'approved_at' => null])->save();

            return $sheet;
        });

        $this->logger->log('salary', 'sheet_cancelled', $sheet, "Cancelled salary sheet #{$sheet->id}");

        return $this->find($sheet->id);
    }

    /**
     * Refuse changes to a month whose sheet is already approved or paid.
     */
    public function assertOpen(int $teacherId, string $month): void
    {
        $sheet = SalarySheet::query()->where('teacher_id', $teacherId)->where('month', $month)->lockForUpdate()->first();

        if ($sheet !== null && $this->isLocked($sheet)) {
            throw new DomainException(__('salary.sheet_locked'), 'salary_sheet_locked');
        }
    }

    /**
     * Keep a not yet approved sheet in step with the month's adjustments.
     */
    public function syncAdjustments(int $teacherId, string $month): void
    {
        $sheet = SalarySheet::query()->where('teacher_id', $teacherId)->where('month', $month)
            ->where('status', SalarySheetStatus::Generated->value)->lockForUpdate()->first();

        if ($sheet === null) {
            return;
        }

        $this->applyAdjustments($sheet, collect(SalaryAdjustment::query()->where('teacher_id', $teacherId)->where('month', $month)->get()->all()));
        $sheet->save();
    }

    private function isLocked(SalarySheet $sheet): bool
    {
        return in_array($sheet->status, [SalarySheetStatus::Approved, SalarySheetStatus::Paid], true);
    }

    /**
     * gross = basic + allowances + bonuses; net = gross − deduction, never below zero.
     *
     * @param  Collection<int, SalaryAdjustment>  $adjustments
     */
    private function applyAdjustments(SalarySheet $sheet, Collection $adjustments): void
    {
        $sum = fn (SalaryAdjustmentType $type): int => $adjustments
            ->filter(fn (SalaryAdjustment $adjustment): bool => $adjustment->type === $type)
            ->reduce(fn (int $total, SalaryAdjustment $adjustment): int => $total + Money::toCents($adjustment->amount), 0);

        $bonus = $sum(SalaryAdjustmentType::Bonus);
        $festival = $sum(SalaryAdjustmentType::FestivalBonus);
        $deduction = $sum(SalaryAdjustmentType::Deduction);
        $gross = Money::toCents($sheet->basic) + Money::toCents($sheet->house_rent) + Money::toCents($sheet->medical)
            + Money::toCents($sheet->other_allowance) + $bonus + $festival;

        $sheet->fill([
            'bonus' => Money::fromCents($bonus),
            'festival_bonus' => Money::fromCents($festival),
            'deduction' => Money::fromCents($deduction),
            'gross' => Money::fromCents($gross),
            'net' => Money::fromCents(max(0, $gross - $deduction)),
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<SalarySheet>
     */
    private function query(array $filters, ?string $search): Builder
    {
        return SalarySheet::query()
            ->when($filters['month'] ?? null, fn (Builder $q, mixed $value) => $q->where('month', $value))
            ->when($filters['status'] ?? null, fn (Builder $q, mixed $value) => $q->where('status', $value))
            ->when($filters['teacher_id'] ?? null, fn (Builder $q, mixed $value) => $q->where('teacher_id', $value))
            ->when($search, fn (Builder $q, string $term) => $q->whereHas('teacher', fn (Builder $teacher) => TeacherSearch::apply($teacher, $term)));
    }
}
