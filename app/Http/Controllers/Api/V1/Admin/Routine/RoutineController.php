<?php

namespace App\Http\Controllers\Api\V1\Admin\Routine;

use App\Http\Controllers\Controller;
use App\Http\Requests\Routine\RoutineRequest;
use App\Http\Resources\Academic\AcademicSessionResource;
use App\Http\Resources\Routine\RoutineResource;
use App\Models\ClassRoutine;
use App\Services\Routine\RoutineService;
use App\Support\TimeValue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class RoutineController extends Controller
{
    public function __construct(private readonly RoutineService $routines) {}

    /**
     * Weekly grid for a section, teacher or classroom: `{session, days, periods, entries}`.
     */
    public function index(Request $request): JsonResponse
    {
        $grid = $this->routines->grid([
            'academic_session_id' => $request->input('academic_session_id'),
            'section_id' => $request->input('section_id'),
            'teacher_id' => $request->input('teacher_id'),
            'classroom_id' => $request->input('classroom_id'),
        ]);

        return response()->json(['data' => [
            'session' => new AcademicSessionResource($grid['session']),
            'days' => RoutineService::days($grid['entries']->pluck('day_of_week')),
            'periods' => $grid['periods']->map(fn ($period): array => [
                'id' => $period->id,
                'shift_id' => $period->shift_id,
                'shift' => $period->shift?->name,
                'name' => $period->name,
                'start_time' => TimeValue::short($period->start_time),
                'end_time' => TimeValue::short($period->end_time),
                'sort_order' => $period->sort_order,
                'is_break' => $period->is_break,
            ])->values(),
            'entries' => RoutineResource::collection($grid['entries']),
        ]]);
    }

    public function store(RoutineRequest $request): JsonResponse
    {
        return (new RoutineResource($this->routines->create($request->validated())))->response()->setStatusCode(201);
    }

    public function update(RoutineRequest $request, int $id): RoutineResource
    {
        return new RoutineResource($this->routines->update($this->routines->find($id), $request->validated()));
    }

    public function destroy(int $id): Response
    {
        $this->routines->delete($this->routines->find($id));

        return response()->noContent();
    }

    /**
     * Dry run: reports every conflict the entry would cause without saving it.
     */
    public function checkConflicts(RoutineRequest $request): JsonResponse
    {
        $existing = $request->integer('id') ? ClassRoutine::query()->find($request->integer('id')) : null;

        return response()->json(['data' => ['conflicts' => $this->routines->check($request->validated(), $existing)]]);
    }
}
