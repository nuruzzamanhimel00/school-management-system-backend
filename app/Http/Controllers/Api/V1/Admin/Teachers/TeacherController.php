<?php

namespace App\Http\Controllers\Api\V1\Admin\Teachers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Teachers\ResetTeacherPasswordRequest;
use App\Http\Requests\Teachers\TeacherPhotoRequest;
use App\Http\Requests\Teachers\TeacherRequest;
use App\Http\Resources\Teachers\TeacherResource;
use App\Models\Teacher;
use App\Services\Routine\RoutineService;
use App\Services\Routine\TeacherRoutineService;
use App\Services\Teachers\TeacherService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

class TeacherController extends Controller
{
    public function __construct(
        private readonly TeacherService $teachers,
        private readonly TeacherRoutineService $routines,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->input('filter', []);

        return TeacherResource::collection($this->teachers->paginate(
            is_array($filters) ? $filters : [],
            $request->string('search')->toString() ?: null,
            $request->string('sort')->toString(),
            Pagination::perPage($request),
        ));
    }

    /**
     * Dropdown rows `[{value, label, label_bn, employee_id}]` for active teachers.
     */
    public function options(): JsonResponse
    {
        $rows = Teacher::query()->with('user')->where('employment_status', 'active')->get()
            ->sortBy(fn (Teacher $teacher) => $teacher->user->name)
            ->map(fn (Teacher $teacher): array => [
                'value' => $teacher->id,
                'label' => $teacher->user->name.' ('.$teacher->employee_id.')',
                'label_bn' => ($teacher->name_bn ?? $teacher->user->name).' ('.$teacher->employee_id.')',
            ])->values();

        return response()->json(['data' => $rows]);
    }

    public function store(TeacherRequest $request): JsonResponse
    {
        $teacher = $this->teachers->create($request->validated());

        return (new TeacherResource($teacher))->response()->setStatusCode(201)
            ->header('Location', route('api.v1.admin.teachers.show', $teacher->id));
    }

    public function show(int $id): TeacherResource
    {
        return new TeacherResource($this->teachers->find($id));
    }

    public function update(TeacherRequest $request, int $id): TeacherResource
    {
        return new TeacherResource($this->teachers->update($this->teachers->find($id), $request->validated()));
    }

    public function destroy(int $id): Response
    {
        $this->teachers->delete($this->teachers->find($id));

        return response()->noContent();
    }

    /**
     * Teacher-wise routine: the teacher's week (Saturday–Friday) containing `?date=`.
     */
    public function routine(Request $request, int $id): JsonResponse
    {
        $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);
        $date = $request->filled('date') ? Carbon::parse($request->string('date')->toString()) : now();
        $week = $this->routines->week($this->teachers->find($id), $date);

        return response()->json(['data' => [
            'session' => $week['session'] ? ['id' => $week['session']->id, 'name' => $week['session']->name] : null,
            'week_start' => $week['week_start'],
            'week_end' => $week['week_end'],
            'days' => RoutineService::days(array_column($week['items'], 'day_of_week')),
            'items' => $week['items'],
        ]]);
    }

    public function photo(TeacherPhotoRequest $request, int $id): TeacherResource
    {
        return new TeacherResource($this->teachers->storePhoto($this->teachers->find($id), $request->file('photo')));
    }

    public function destroyPhoto(int $id): TeacherResource
    {
        return new TeacherResource($this->teachers->destroyPhoto($this->teachers->find($id)));
    }

    public function resetPassword(ResetTeacherPasswordRequest $request, int $id): Response
    {
        $this->teachers->resetPassword($this->teachers->find($id), $request->validated('password'));

        return response()->noContent();
    }
}
