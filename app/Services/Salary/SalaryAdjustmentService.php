<?php

namespace App\Services\Salary;

use App\Enums\EmploymentStatus;
use App\Exceptions\DomainException;
use App\Models\SalaryAdjustment;
use App\Models\Teacher;
use App\Models\User;
use App\Support\ActivityLogger;
use App\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Bonus, festival bonus and deduction of one teacher in one month.
 */
class SalaryAdjustmentService
{
    public function __construct(
        private readonly SalarySheetService $sheets,
        private readonly SalaryStructureService $structures,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, SalaryAdjustment>
     */
    public function paginate(array $filters, ?string $search, int $perPage): LengthAwarePaginator
    {
        return SalaryAdjustment::query()->with('teacher.user')
            ->when($filters['month'] ?? null, fn (Builder $q, mixed $value) => $q->where('month', $value))
            ->when($filters['teacher_id'] ?? null, fn (Builder $q, mixed $value) => $q->where('teacher_id', $value))
            ->when($filters['type'] ?? null, fn (Builder $q, mixed $value) => $q->where('type', $value))
            ->when($search, fn (Builder $q, string $term) => $q->whereHas('teacher', fn (Builder $teacher) => TeacherSearch::apply($teacher, $term)))
            ->orderByDesc('month')->orderByDesc('id')
            ->paginate($perPage);
    }

    public function find(int $id): SalaryAdjustment
    {
        return SalaryAdjustment::query()->with('teacher.user')->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): SalaryAdjustment
    {
        $adjustment = DB::transaction(function () use ($data, $actor): SalaryAdjustment {
            $this->sheets->assertOpen((int) $data['teacher_id'], (string) $data['month']);
            $adjustment = SalaryAdjustment::query()->create($data + ['created_by' => $actor->id]);
            $this->sheets->syncAdjustments($adjustment->teacher_id, $adjustment->month);

            return $adjustment;
        });

        $this->logger->log('salary', 'adjustment_created', $adjustment, "Added salary adjustment #{$adjustment->id}");

        return $this->find($adjustment->id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(SalaryAdjustment $adjustment, array $data): SalaryAdjustment
    {
        DB::transaction(function () use ($adjustment, $data): void {
            $oldTeacher = $adjustment->teacher_id;
            $oldMonth = $adjustment->month;

            $this->sheets->assertOpen($oldTeacher, $oldMonth);
            $this->sheets->assertOpen((int) $data['teacher_id'], (string) $data['month']);
            $adjustment->fill($data)->save();
            $this->sheets->syncAdjustments($oldTeacher, $oldMonth);
            $this->sheets->syncAdjustments($adjustment->teacher_id, $adjustment->month);
        });

        $this->logger->log('salary', 'adjustment_updated', $adjustment, "Updated salary adjustment #{$adjustment->id}");

        return $this->find($adjustment->id);
    }

    public function delete(SalaryAdjustment $adjustment): void
    {
        DB::transaction(function () use ($adjustment): void {
            $this->sheets->assertOpen($adjustment->teacher_id, $adjustment->month);
            $adjustment->delete();
            $this->sheets->syncAdjustments($adjustment->teacher_id, $adjustment->month);
        });

        $this->logger->log('salary', 'adjustment_deleted', $adjustment, "Deleted salary adjustment #{$adjustment->id}");
    }

    /**
     * The same bonus or deduction for every serving teacher who has a salary structure that month.
     *
     * @param  array{month: string, type: string, calc: string, value: int|float|string, reason?: string|null}  $data
     * @return array{created: int, skipped: int} skipped = teachers whose sheet is already approved or paid
     */
    public function bulk(array $data, User $actor): array
    {
        $result = DB::transaction(function () use ($data, $actor): array {
            $teacherIds = array_values(Teacher::query()
                ->whereIn('employment_status', [EmploymentStatus::Active->value, EmploymentStatus::OnLeave->value])
                ->pluck('id')->map(fn (mixed $id): int => (int) $id)->all());

            $created = 0;
            $skipped = 0;

            foreach ($this->structures->inForce($teacherIds, $data['month']) as $teacherId => $structure) {
                $cents = $data['calc'] === 'fixed'
                    ? Money::toCents($data['value'])
                    : (int) round(Money::toCents($structure->basic_salary) * (float) $data['value'] / 100);

                if ($cents <= 0) {
                    continue;
                }

                try {
                    $this->sheets->assertOpen($teacherId, $data['month']);
                } catch (DomainException) {
                    $skipped++;

                    continue;
                }

                SalaryAdjustment::query()->create([
                    'teacher_id' => $teacherId,
                    'month' => $data['month'],
                    'type' => $data['type'],
                    'amount' => Money::fromCents($cents),
                    'reason' => $data['reason'] ?? null,
                    'created_by' => $actor->id,
                ]);
                $this->sheets->syncAdjustments($teacherId, $data['month']);
                $created++;
            }

            return ['created' => $created, 'skipped' => $skipped];
        });

        $this->logger->log('salary', 'adjustments_bulk', null, "Added {$data['type']} for {$result['created']} teacher(s) in {$data['month']}");

        return $result;
    }
}
