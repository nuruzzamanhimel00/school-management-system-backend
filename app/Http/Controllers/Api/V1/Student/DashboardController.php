<?php

namespace App\Http\Controllers\Api\V1\Student;

use App\Http\Controllers\Api\V1\StudentPanelController;
use App\Http\Resources\Academic\CalendarEventResource;
use App\Http\Resources\Notices\NoticeResource;
use App\Http\Resources\Students\StudentResource;
use App\Services\Attendance\StudentAttendanceService;
use App\Services\Learning\HomeworkService;
use App\Services\Notices\NoticeService;
use App\Services\StudentPanel\SectionRoutineService;
use App\Services\StudentPanel\StudentPanelService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends StudentPanelController
{
    public function __construct(
        private readonly StudentPanelService $panel,
        private readonly SectionRoutineService $routines,
        private readonly StudentAttendanceService $attendance,
        private readonly NoticeService $notices,
        private readonly HomeworkService $homeworks,
    ) {}

    public function summary(Request $request): JsonResponse
    {
        $student = $this->student($request);
        $enrollment = $this->panel->enrollment($student);
        $today = now();
        $month = $this->attendance->studentMonth($student, $today->format('Y-m'));
        $week = $this->routines->week($enrollment?->section_id, $today);

        return response()->json(['data' => [
            'student' => StudentResource::brief($student),
            'enrollment' => $enrollment ? StudentResource::enrollment($enrollment) : null,
            'today_routine' => collect($week['items'])->where('date', $today->toDateString())->values()->all(),
            'attendance' => ['month' => $month['month'], 'percentage' => $month['percentage'], 'counts' => $month['counts']],
            'pending_homework' => $this->homeworks->pendingCount($student),
            'notices' => NoticeResource::collection($this->notices->visibleToStudent($student)->limit(5)->get())->resolve($request),
            'events' => CalendarEventResource::collection($this->panel->events(5))->resolve($request),
        ]]);
    }
}
