<?php

namespace App\Http\Controllers\Api\V1\Student;

use App\Http\Controllers\Api\V1\StudentPanelController;
use App\Http\Resources\Students\StudentResource;
use App\Services\Attendance\StudentAttendanceService;
use App\Services\StudentPanel\SectionRoutineService;
use App\Services\StudentPanel\StudentPanelService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * The student's own profile, subjects, routine and attendance (read only).
 */
class ProfileController extends StudentPanelController
{
    public function __construct(
        private readonly StudentPanelService $panel,
        private readonly SectionRoutineService $routines,
        private readonly StudentAttendanceService $attendance,
    ) {}

    public function show(Request $request): StudentResource
    {
        $student = $this->student($request);
        $student->load([
            'user', 'guardians', 'enrollments.section.schoolClass', 'enrollments.section.shift',
            'enrollments.group', 'enrollments.academicSession', 'enrollments.subjects.subject',
        ]);

        return new StudentResource($student);
    }

    public function subjects(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->panel->subjects($this->student($request))]);
    }

    /**
     * The week (Saturday–Friday) containing `?date=` (default today).
     */
    public function routine(Request $request): JsonResponse
    {
        $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);
        $date = $request->filled('date') ? Carbon::parse($request->string('date')->toString()) : now();

        return response()->json(['data' => $this->routines->week($this->student($request)->currentEnrollment()?->section_id, $date)]);
    }

    /**
     * `?month=YYYY-MM` (default this month).
     */
    public function attendance(Request $request): JsonResponse
    {
        $data = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);

        return response()->json(['data' => $this->attendance->studentMonth($this->student($request), $data['month'] ?? now()->format('Y-m'))]);
    }
}
