<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Http\Requests\Attendance\MarkStudentAttendanceRequest;
use App\Models\Section;
use App\Models\User;
use App\Services\Attendance\StudentAttendanceService;
use App\Services\Attendance\TeacherAttendanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Attendance in the teacher panel: mark the students of the sections the teacher is responsible for
 * (class teacher → daily, subject teacher → subject-wise) and the teacher's own check-in/out and history.
 */
class AttendanceController extends TeacherPanelController
{
    public function __construct(
        private readonly StudentAttendanceService $students,
        private readonly TeacherAttendanceService $teachers,
    ) {}

    public function sheet(Request $request): JsonResponse
    {
        $data = $request->validate([
            'section_id' => ['required', 'integer'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'subject_id' => ['nullable', 'integer'],
        ]);
        $section = Section::query()->findOrFail((int) $data['section_id']);
        $subjectId = isset($data['subject_id']) ? (int) $data['subject_id'] : null;
        $this->students->assertTeacherMay($this->teacher($request), $section, $subjectId);

        return response()->json(['data' => $this->students->sheet($section, isset($data['date']) ? Carbon::parse($data['date']) : now(), $subjectId)]);
    }

    public function store(MarkStudentAttendanceRequest $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validated();
        $section = Section::query()->findOrFail((int) $data['section_id']);
        $subjectId = isset($data['subject_id']) ? (int) $data['subject_id'] : null;
        $this->students->assertTeacherMay($this->teacher($request), $section, $subjectId);

        return response()->json(['data' => $this->students->mark($section, Carbon::parse($data['date']), $subjectId, $data['entries'], $actor)]);
    }

    /**
     * The teacher's own month (`?month=YYYY-MM`, default this month) and today's check-in state.
     */
    public function me(Request $request): JsonResponse
    {
        $data = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $teacher = $this->teacher($request);
        $today = $this->teachers->todayFor($teacher);

        return response()->json(['data' => $this->teachers->teacherMonth($teacher, $data['month'] ?? now()->format('Y-m')) + [
            'today' => $today === null ? null : [
                'date' => $today->date->toDateString(),
                'status' => $today->status->value,
                'check_in_at' => $today->check_in_at === null ? null : substr($today->check_in_at, 0, 5),
                'check_out_at' => $today->check_out_at === null ? null : substr($today->check_out_at, 0, 5),
            ],
        ]]);
    }

    public function checkIn(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $row = $this->teachers->checkIn($this->teacher($request), $actor);

        return response()->json(['data' => ['status' => $row->status->value, 'check_in_at' => substr((string) $row->check_in_at, 0, 5), 'late_minutes' => $row->late_minutes]]);
    }

    public function checkOut(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $row = $this->teachers->checkOut($this->teacher($request), $actor);

        return response()->json(['data' => ['check_out_at' => substr((string) $row->check_out_at, 0, 5), 'early_leave_minutes' => $row->early_leave_minutes]]);
    }
}
