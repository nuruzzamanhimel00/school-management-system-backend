<?php

namespace App\Services\Routine;

use App\Models\ClassRoutine;
use App\Models\RoutineCancellation;
use App\Services\Academic\CatalogService;
use App\Support\ActivityLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * Cancelling one class on one date (spec §4 "Class cancellation").
 */
class CancellationService extends CatalogService
{
    /** @var list<string> */
    protected array $searchable = ['reason'];

    /** @var list<string> */
    protected array $sortable = ['id', 'date'];

    protected string $defaultSort = '-date';

    /** @var list<string> */
    protected array $with = ['routine.section.schoolClass', 'routine.section.shift', 'routine.period', 'routine.subject', 'routine.teacher.user'];

    public function __construct(ActivityLogger $logger, private readonly RoutineDateGuard $guard)
    {
        parent::__construct($logger);
    }

    protected function module(): string
    {
        return 'routines';
    }

    protected function model(): string
    {
        return RoutineCancellation::class;
    }

    protected function noun(): string
    {
        return 'class cancellation';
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

        if (! empty($filters['section_id'])) {
            $sectionId = $filters['section_id'];
            $query->whereHas('routine', fn (Builder $r) => $r->where('section_id', $sectionId));
        }

        if (! empty($filters['teacher_id'])) {
            $teacherId = $filters['teacher_id'];
            $query->whereHas('routine', fn (Builder $r) => $r->where('teacher_id', $teacherId));
        }
    }

    public function create(array $data): Model
    {
        $routine = ClassRoutine::query()->findOrFail((int) $data['class_routine_id']);
        $date = Carbon::parse((string) $data['date']);

        $this->guard->assertDateAllowed($routine, $date);
        $this->guard->assertNotChanged($routine, $date);

        return parent::create($data);
    }
}
