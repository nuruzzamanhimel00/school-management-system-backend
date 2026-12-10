<?php

namespace App\Http\Controllers\Api\V1\Admin\Attendance;

use App\Enums\AttendanceStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\CorrectAttendanceRequest;
use App\Http\Requests\Attendance\MarkStudentAttendanceRequest;
use App\Models\Section;
use App\Models\StudentAttendance;
use App\Models\User;
use App\Services\Attendance\StudentAttendanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class StudentAttendanceController extends Controller
{
    public function __construct(private readonly StudentAttendanceService $attendance) {}

    /**
     * `?section_id=&date=&subject_id=` — the sheet to fill in.
     */
    public function sheet(Request $request): JsonResponse
    {
        $data = $request->validate([
            'section_id' => ['required', 'integer'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'subject_id' => ['nullable', 'integer'],
        ]);

        return response()->json(['data' => $this->attendance->sheet(
            Section::query()->findOrFail((int) $data['section_id']),
            isset($data['date']) ? Carbon::parse($data['date']) : now(),
            isset($data['subject_id']) ? (int) $data['subject_id'] : null,
        )]);
    }

    public function store(MarkStudentAttendanceRequest $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validated();

        return response()->json(['data' => $this->attendance->mark(
            Section::query()->findOrFail((int) $data['section_id']),
            Carbon::parse($data['date']),
            isset($data['subject_id']) ? (int) $data['subject_id'] : null,
            $data['entries'],
            $actor,
        )]);
    }

    /**
     * One mark with its correction history.
     */
    public function show(int $id): JsonResponse
    {
        $row = $this->attendance->findAttendance($id);

        return response()->json(['data' => $this->payload($row)]);
    }

    public function correct(CorrectAttendanceRequest $request, int $id): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $row = $this->attendance->correct($this->attendance->findAttendance($id), AttendanceStatus::from($request->validated('status')), $request->validated('reason'), $actor);

        return response()->json(['data' => $this->payload($row)]);
    }

    /**
     * `?section_id=&month=YYYY-MM&subject_id=` — monthly register with counts and percentages.
     */
    public function monthly(Request $request): JsonResponse
    {
        $data = $request->validate([
            'section_id' => ['required', 'integer'],
            'month' => ['required', 'date_format:Y-m'],
            'subject_id' => ['nullable', 'integer'],
        ]);

        return response()->json(['data' => $this->attendance->monthly(
            Section::query()->findOrFail((int) $data['section_id']),
            $data['month'],
            isset($data['subject_id']) ? (int) $data['subject_id'] : null,
        )]);
    }

    /**
     * Queue the monthly summary e-mail to the guardians of a section.
     */
    public function emailMonthly(Request $request): JsonResponse
    {
        $data = $request->validate(['section_id' => ['required', 'integer'], 'month' => ['required', 'date_format:Y-m']]);

        return response()->json(['data' => [
            'queued' => $this->attendance->emailMonthly(Section::query()->findOrFail((int) $data['section_id']), $data['month']),
        ]]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(StudentAttendance $row): array
    {
        return [
            'id' => $row->id,
            'student_id' => $row->student_id,
            'student_name' => $row->student->name,
            'date' => $row->date->toDateString(),
            'status' => $row->status->value,
            'remarks' => $row->remarks,
            'corrections' => $row->corrections->map(fn ($c): array => [
                'old_status' => $c->old_status,
                'new_status' => $c->new_status,
                'reason' => $c->reason,
                'by' => $c->corrector?->name,
                'at' => $c->created_at?->toIso8601String(),
            ])->values()->all(),
        ];
    }
}
