<?php

namespace App\Services\Salary;

use App\Models\SalaryStructure;
use App\Models\Teacher;
use App\Support\ActivityLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class SalaryStructureService
{
    private const ALLOWANCES = ['house_rent', 'medical_allowance', 'other_allowance'];

    public function __construct(private readonly ActivityLogger $logger) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, SalaryStructure>
     */
    public function paginate(array $filters, ?string $search, int $perPage): LengthAwarePaginator
    {
        $query = SalaryStructure::query()->with('teacher.user')
            ->when($filters['teacher_id'] ?? null, fn (Builder $q, mixed $id) => $q->where('teacher_id', $id))
            ->when($search, fn (Builder $q, string $term) => $q->whereHas('teacher', fn (Builder $teacher) => TeacherSearch::apply($teacher, $term)));

        $active = $filters['is_active'] ?? null;

        if ($active !== null && $active !== '') {
            $query->where('is_active', filter_var($active, FILTER_VALIDATE_BOOLEAN));
        }

        return $query
            ->orderBy(Teacher::query()->withTrashed()->select('employee_id')->whereColumn('teachers.id', 'salary_structures.teacher_id'))
            ->orderByDesc('effective_from')->orderByDesc('id')
            ->paginate($perPage);
    }

    public function find(int $id): SalaryStructure
    {
        return SalaryStructure::query()->with('teacher.user')->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): SalaryStructure
    {
        $structure = SalaryStructure::query()->create($this->prepare($data));

        $this->logger->log('salary', 'structure_created', $structure, "Created salary structure #{$structure->id}");

        return $this->find($structure->id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(SalaryStructure $structure, array $data): SalaryStructure
    {
        $structure->fill($this->prepare($data))->save();

        $this->logger->log('salary', 'structure_updated', $structure, "Updated salary structure #{$structure->id}", ['fields' => array_keys($data)]);

        return $this->find($structure->id);
    }

    /**
     * Salary sheets keep their own copy of the amounts, so a structure can always be removed.
     */
    public function delete(SalaryStructure $structure): void
    {
        $structure->delete();

        $this->logger->log('salary', 'structure_deleted', $structure, "Deleted salary structure #{$structure->id}");
    }

    /**
     * The structure in force in a month for each teacher: the latest active one that starts on or before
     * the end of that month.
     *
     * @param  list<int>  $teacherIds
     * @return Collection<int, SalaryStructure> keyed by teacher id
     */
    public function inForce(array $teacherIds, string $month): Collection
    {
        $monthEnd = Carbon::parse("$month-01")->endOfMonth()->toDateString();

        return SalaryStructure::query()
            ->whereIn('teacher_id', $teacherIds)->where('is_active', true)->whereDate('effective_from', '<=', $monthEnd)
            ->orderByDesc('effective_from')->orderByDesc('id')->get()
            ->unique('teacher_id')->keyBy('teacher_id')->toBase();
    }

    /**
     * @return list<array{id: int, label: string, label_bn: string, employee_id: string}>
     */
    public function teacherOptions(): array
    {
        return array_values(Teacher::query()->with('user')->whereIn('employment_status', ['active', 'on_leave'])->get()
            ->sortBy(fn (Teacher $teacher): string => $teacher->user->name)
            ->map(fn (Teacher $teacher): array => [
                'id' => $teacher->id,
                'label' => $teacher->user->name.' ('.$teacher->employee_id.')',
                'label_bn' => ($teacher->name_bn ?? $teacher->user->name).' ('.$teacher->employee_id.')',
                'employee_id' => $teacher->employee_id,
            ])->all());
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function prepare(array $data): array
    {
        foreach (self::ALLOWANCES as $column) {
            if (array_key_exists($column, $data)) {
                $data[$column] ??= 0;
            }
        }

        return $data;
    }
}
