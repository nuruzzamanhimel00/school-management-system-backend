<?php

namespace App\Http\Controllers\Api\V1\ParentPanel;

use App\Http\Resources\Students\StudentResource;
use App\Models\Student;
use App\Services\Attendance\StudentAttendanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Collection;

/**
 * "Multiple children management": the guardian's children, one child's profile and attendance.
 */
class ChildController extends ParentPanelController
{
    public function __construct(private readonly StudentAttendanceService $attendance) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return StudentResource::collection($this->load($this->guardian($request)->students()->with('media')->get()));
    }

    public function show(Request $request, int $id): StudentResource
    {
        $student = $this->load(collect([$this->child($request, $id)]))->first();
        $student->load('enrollments.subjects.subject');

        return new StudentResource($student);
    }

    /**
     * `?month=YYYY-MM` (default this month).
     */
    public function attendance(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);

        return response()->json(['data' => $this->attendance->studentMonth($this->child($request, $id), $data['month'] ?? now()->format('Y-m'))]);
    }

    /**
     * @param  Collection<int, Student>  $students
     * @return Collection<int, Student>
     */
    private function load(Collection $students): Collection
    {
        return $students->each(fn (Student $student) => $student->load(['enrollments.section.schoolClass', 'enrollments.section.shift', 'enrollments.group', 'enrollments.academicSession']));
    }
}
