<?php

namespace App\Http\Controllers\Api\V1\ParentPanel;

use App\Http\Resources\Students\StudentResource;
use App\Models\AcademicSession;
use App\Models\Student;
use App\Services\Attendance\StudentAttendanceService;
use App\Services\Notices\NoticeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends ParentPanelController
{
    public function __construct(
        private readonly StudentAttendanceService $attendance,
        private readonly NoticeService $notices,
    ) {}

    public function summary(Request $request): JsonResponse
    {
        $guardian = $this->guardian($request);
        $today = now();
        $month = $today->format('Y-m');
        $sessionId = AcademicSession::current()?->id;

        $children = $guardian->students()->with(['media', 'enrollments.section.schoolClass', 'enrollments.section.shift'])->get()
            ->map(function (Student $student) use ($today, $month, $sessionId): array {
                $enrollment = $student->enrollments->firstWhere('academic_session_id', $sessionId);

                return StudentResource::brief($student) + [
                    'status' => $student->status->value,
                    'enrollment' => $enrollment ? StudentResource::enrollment($enrollment) : null,
                    'attendance_today' => $this->attendance->statusOn($student, $today),
                    'attendance_month_percentage' => $this->attendance->studentMonth($student, $month)['percentage'],
                ];
            })->values()->all();

        return response()->json(['data' => [
            'guardian' => ['id' => $guardian->id, 'name' => $guardian->name],
            'children' => $children,
            'notices_count' => $this->notices->visibleToGuardian($guardian)->count(),
            'month' => $month,
        ]]);
    }
}
