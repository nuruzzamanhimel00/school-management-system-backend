<?php

namespace App\Services\Routine;

use App\Exceptions\DomainException;
use App\Models\ClassRoutine;
use App\Models\RoutineSubstitution;
use App\Models\Teacher;
use App\Services\Academic\CatalogService;
use App\Support\ActivityLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Substitute teacher for one class on one date (spec §4).
 */
class SubstitutionService extends CatalogService
{
    /** @var list<string> */
    protected array $searchable = ['reason'];

    /** @var list<string> */
    protected array $sortable = ['id', 'date'];

    protected string $defaultSort = '-date';

    /** @var list<string> */
    protected array $with = ['routine.section.schoolClass', 'routine.section.shift', 'routine.period', 'routine.subject', 'routine.teacher.user', 'substitute.user'];

    public function __construct(
        ActivityLogger $logger,
        private readonly RoutineConflictDetector $detector,
        private readonly RoutineDateGuard $guard,
    ) {
        parent::__construct($logger);
    }

    protected function module(): string
    {
        return 'routines';
    }

    protected function model(): string
    {
        return RoutineSubstitution::class;
    }

    protected function noun(): string
    {
        return 'substitution';
    }

    protected function createDefaults(): array
    {
        return ['created_by' => Auth::id()];
    }

    protected function applyExtraFilters(Builder $query, array $filters): void
    {
        if (! empty($filters['from'])) {
            $query->whereDate('date', '>=', $filters['from']);
        }

        if (! empty($filters['to'])) {
            $query->whereDate('date', '<=', $filters['to']);
        }

        if (! empty($filters['teacher_id'])) {
            $teacherId = $filters['teacher_id'];
            $query->where(fn (Builder $q) => $q->where('substitute_teacher_id', $teacherId)
                ->orWhereHas('routine', fn (Builder $r) => $r->where('teacher_id', $teacherId)));
        }

        if (! empty($filters['section_id'])) {
            $sectionId = $filters['section_id'];
            $query->whereHas('routine', fn (Builder $r) => $r->where('section_id', $sectionId));
        }
    }

    public function create(array $data): Model
    {
        $this->validateRules($data, null);

        return parent::create($data);
    }

    public function update(Model $model, array $data): Model
    {
        assert($model instanceof RoutineSubstitution);
        $this->validateRules($data, $model);

        return parent::update($model, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function validateRules(array $data, ?RoutineSubstitution $existing): void
    {
        $routine = ClassRoutine::query()->with('period')->findOrFail((int) $data['class_routine_id']);
        $date = Carbon::parse((string) $data['date']);
        $substitute = Teacher::query()->findOrFail((int) $data['substitute_teacher_id']);

        $this->guard->assertDateAllowed($routine, $date);
        $this->guard->assertNotChanged($routine, $date, $existing?->id);

        if ($substitute->id === $routine->teacher_id) {
            throw new DomainException(__('messages.substitute_same_teacher'), 'substitute_same_teacher', 422);
        }

        if ($substitute->employment_status->value !== 'active') {
            throw new DomainException(__('messages.teacher_not_active'), 'teacher_not_active', 422);
        }

        $overlapping = $this->detector->overlappingPeriodIds($routine->period);

        $busyRegular = ClassRoutine::query()
            ->where('academic_session_id', $routine->academic_session_id)
            ->where('day_of_week', $routine->day_of_week)
            ->where('teacher_id', $substitute->id)
            ->whereIn('period_id', $overlapping)
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('routine_cancellations')
                ->whereColumn('routine_cancellations.class_routine_id', 'class_routines.id')
                ->whereDate('routine_cancellations.date', $date))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('routine_substitutions')
                ->whereColumn('routine_substitutions.class_routine_id', 'class_routines.id')
                ->whereDate('routine_substitutions.date', $date))
            ->exists();

        $busySubstituting = RoutineSubstitution::query()
            ->where('substitute_teacher_id', $substitute->id)
            ->whereDate('date', $date)
            ->when($existing, fn ($q, RoutineSubstitution $e) => $q->where('id', '!=', $e->id))
            ->whereHas('routine', fn (Builder $r) => $r->whereIn('period_id', $overlapping))
            ->exists();

        if ($busyRegular || $busySubstituting) {
            throw new DomainException(__('messages.substitute_busy'), 'substitute_busy');
        }
    }
}
