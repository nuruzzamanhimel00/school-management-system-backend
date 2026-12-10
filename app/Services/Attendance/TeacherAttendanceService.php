<?php

namespace App\Services\Attendance;

use App\Enums\AttendanceStatus;
use App\Enums\EmploymentStatus;
use App\Exceptions\DomainException;
use App\Models\Teacher;
use App\Models\TeacherAttendance;
use App\Models\User;
use App\Support\ActivityLogger;
use App\Support\SettingsRepository;
use Carbon\CarbonInterface;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Teacher attendance (spec §8): the office marks a day for all teachers, or a teacher checks in/out
 * themselves. Late and early-leave minutes are measured against the working hours in the settings.
 */
class TeacherAttendanceService
{
    public function __construct(
        private readonly AttendanceCalendar $calendar,
        private readonly SettingsRepository $settings,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * Every active teacher with the record of the date (if any).
     *
     * @return array<string, mixed>
     */
    public function sheet(CarbonInterface $date): array
    {
        $teachers = $this->activeTeachers();
        $records = TeacherAttendance::query()->whereDate('date', $date->toDateString())->get()->keyBy('teacher_id');

        return [
            'date' => $date->toDateString(),
            'off_day' => $this->calendar->isOffDay($date) ? ($this->calendar->isWeekend($date) ? 'weekend' : 'holiday') : null,
            'future' => $date->isFuture() && ! $date->isToday(),
            'working_hours' => ['start' => $this->start(), 'end' => $this->end(), 'grace_minutes' => $this->grace()],
            'rows' => $teachers->map(function (Teacher $teacher) use ($records): array {
                $row = $records->get($teacher->id);

                return [
                    'teacher_id' => $teacher->id,
                    'employee_id' => $teacher->employee_id,
                    'name' => $teacher->user->name,
                    'name_bn' => $teacher->name_bn,
                    'status' => $row?->status->value,
                    'check_in_at' => $this->hm($row?->check_in_at),
                    'check_out_at' => $this->hm($row?->check_out_at),
                    'late_minutes' => $row->late_minutes ?? 0,
                    'early_leave_minutes' => $row->early_leave_minutes ?? 0,
                    'remarks' => $row?->remarks,
                ];
            })->values()->all(),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $entries  teacher_id, status, check_in_at, check_out_at, late_minutes, early_leave_minutes, remarks
     * @return array{saved: int}
     */
    public function mark(CarbonInterface $date, array $entries, User $actor): array
    {
        $this->calendar->assertMarkable($date);
        $active = $this->activeTeachers()->pluck('id')->all();

        DB::transaction(function () use ($entries, $date, $actor, $active): void {
            foreach ($entries as $entry) {
                if (! in_array((int) $entry['teacher_id'], $active, true)) {
                    throw new DomainException(__('messages.attendance_entry_invalid'), 'attendance_entry_invalid', 422);
                }

                $checkIn = $entry['check_in_at'] ?? null;
                $checkOut = $entry['check_out_at'] ?? null;
                $status = AttendanceStatus::from((string) $entry['status']);
                $absentLike = in_array($status, [AttendanceStatus::Absent, AttendanceStatus::Leave], true);

                $this->upsert(
                    (int) $entry['teacher_id'], $date,
                    [
                        'status' => $status,
                        'check_in_at' => $absentLike ? null : $checkIn,
                        'check_out_at' => $absentLike ? null : $checkOut,
                        'late_minutes' => $absentLike ? 0 : (int) ($entry['late_minutes'] ?? $this->lateMinutes($checkIn)),
                        'early_leave_minutes' => $absentLike ? 0 : (int) ($entry['early_leave_minutes'] ?? $this->earlyMinutes($checkOut)),
                        'remarks' => $entry['remarks'] ?? null,
                        'marked_by' => $actor->id,
                    ],
                );
            }
        });

        $this->logger->log('attendance', 'teachers_marked', null, "Marked teacher attendance for {$date->toDateString()}", ['count' => count($entries)]);

        return ['saved' => count($entries)];
    }

    /**
     * The signed-in teacher checks in (now).
     */
    public function checkIn(Teacher $teacher, User $actor): TeacherAttendance
    {
        $now = now();
        $this->calendar->assertMarkable($now);
        $time = $now->format('H:i');
        $existing = TeacherAttendance::query()->where('teacher_id', $teacher->id)->whereDate('date', $now->toDateString())->first();

        if ($existing !== null && $existing->check_in_at !== null) {
            throw new DomainException(__('messages.attendance_already_checked_in'), 'attendance_already_checked_in', 422);
        }

        $late = $this->lateMinutes($time);

        $row = $this->upsert(
            $teacher->id, $now,
            ['status' => $late > 0 ? AttendanceStatus::Late : AttendanceStatus::Present, 'check_in_at' => $time, 'late_minutes' => $late, 'marked_by' => $actor->id],
        );

        $this->logger->log('attendance', 'teacher_check_in', $teacher, "Teacher {$teacher->employee_id} checked in at $time");

        return $row;
    }

    /**
     * The signed-in teacher checks out (now).
     */
    public function checkOut(Teacher $teacher, User $actor): TeacherAttendance
    {
        $now = now();
        $row = TeacherAttendance::query()->where('teacher_id', $teacher->id)->whereDate('date', $now->toDateString())->first();

        if ($row === null || $row->check_in_at === null) {
            throw new DomainException(__('messages.attendance_not_checked_in'), 'attendance_not_checked_in', 422);
        }

        if ($row->check_out_at !== null) {
            throw new DomainException(__('messages.attendance_already_checked_out'), 'attendance_already_checked_out', 422);
        }

        $time = $now->format('H:i');
        $row->forceFill(['check_out_at' => $time, 'early_leave_minutes' => $this->earlyMinutes($time), 'marked_by' => $actor->id])->save();

        $this->logger->log('attendance', 'teacher_check_out', $teacher, "Teacher {$teacher->employee_id} checked out at $time");

        return $row;
    }

    /**
     * Monthly register of all active teachers.
     *
     * @return array<string, mixed>
     */
    public function monthly(string $month): array
    {
        [$from, $to] = $this->monthRange($month);
        $teachers = $this->activeTeachers();
        $rows = TeacherAttendance::query()->whereBetween('date', [$from->toDateString(), $to->toDateString()])->get()->groupBy('teacher_id');

        $list = $teachers->map(function (Teacher $teacher) use ($rows): array {
            $mine = $rows->get($teacher->id, collect());

            return ['teacher_id' => $teacher->id, 'employee_id' => $teacher->employee_id, 'name' => $teacher->user->name, 'name_bn' => $teacher->name_bn] + $this->summarise($mine);
        })->values()->all();

        return [
            'month' => $month,
            'days' => $rows->flatten(1)->map(fn (TeacherAttendance $r): string => $r->date->toDateString())->unique()->sort()->values()->all(),
            'teachers' => $list,
        ];
    }

    /**
     * One teacher's month (own history in the teacher panel).
     *
     * @return array<string, mixed>
     */
    public function teacherMonth(Teacher $teacher, string $month): array
    {
        [$from, $to] = $this->monthRange($month);
        $rows = TeacherAttendance::query()->where('teacher_id', $teacher->id)
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])->orderBy('date')->get();

        return ['month' => $month, 'working_hours' => ['start' => $this->start(), 'end' => $this->end()]] + $this->summarise($rows) + [
            'days' => $rows->map(fn (TeacherAttendance $r): array => [
                'date' => $r->date->toDateString(), 'status' => $r->status->value, 'check_in_at' => $this->hm($r->check_in_at),
                'check_out_at' => $this->hm($r->check_out_at), 'late_minutes' => $r->late_minutes, 'early_leave_minutes' => $r->early_leave_minutes, 'remarks' => $r->remarks,
            ])->all(),
        ];
    }

    public function todayFor(Teacher $teacher): ?TeacherAttendance
    {
        return TeacherAttendance::query()->where('teacher_id', $teacher->id)->whereDate('date', now()->toDateString())->first();
    }

    /**
     * @param  Collection<int, TeacherAttendance>  $rows
     * @return array<string, mixed>
     */
    private function summarise(Collection $rows): array
    {
        $counts = AttendanceCalculator::counts($rows->map(fn (TeacherAttendance $r): string => $r->status->value));

        return [
            'counts' => $counts,
            'percentage' => AttendanceCalculator::percentage($counts),
            'late_minutes' => (int) $rows->sum('late_minutes'),
            'early_leave_minutes' => (int) $rows->sum('early_leave_minutes'),
            'by_date' => $rows->mapWithKeys(fn (TeacherAttendance $r): array => [$r->date->toDateString() => $r->status->value])->all(),
        ];
    }

    /**
     * Update the teacher's row of the day or create it. `date` is cast to a date, so the lookup uses whereDate
     * (a plain `date = 'Y-m-d'` match misses on drivers that store a time part).
     *
     * @param  array<string, mixed>  $values
     */
    private function upsert(int $teacherId, CarbonInterface $date, array $values): TeacherAttendance
    {
        $row = TeacherAttendance::query()->where('teacher_id', $teacherId)->whereDate('date', $date->toDateString())->first()
            ?? new TeacherAttendance(['teacher_id' => $teacherId, 'date' => $date->toDateString()]);

        $row->fill($values)->save();

        return $row;
    }

    /**
     * @return Collection<int, Teacher>
     */
    private function activeTeachers(): Collection
    {
        return Teacher::query()->with('user')->where('employment_status', EmploymentStatus::Active->value)->get()
            ->sortBy(fn (Teacher $teacher): string => $teacher->user->name)->values();
    }

    private function lateMinutes(?string $checkIn): int
    {
        if ($checkIn === null || $checkIn === '') {
            return 0;
        }

        $late = $this->minutes($checkIn) - $this->minutes($this->start());

        return $late > $this->grace() ? $late : 0;
    }

    private function earlyMinutes(?string $checkOut): int
    {
        if ($checkOut === null || $checkOut === '') {
            return 0;
        }

        return max(0, $this->minutes($this->end()) - $this->minutes($checkOut));
    }

    private function minutes(string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', substr($time, 0, 5)));

        return $h * 60 + $m;
    }

    private function hm(?string $time): ?string
    {
        return $time === null ? null : substr($time, 0, 5);
    }

    private function start(): string
    {
        return (string) ($this->settings->get('academic', 'teacher_start_time') ?: '08:00');
    }

    private function end(): string
    {
        return (string) ($this->settings->get('academic', 'teacher_end_time') ?: '15:00');
    }

    private function grace(): int
    {
        return (int) $this->settings->get('academic', 'late_grace_minutes');
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function monthRange(string $month): array
    {
        try {
            $start = Carbon::createFromFormat('!Y-m', $month);
        } catch (InvalidFormatException) {
            $start = null;
        }

        if ($start === null) {
            throw new DomainException(__('validation.date_format', ['attribute' => 'month', 'format' => 'Y-m']), 'invalid_month', 422);
        }

        return [$start->copy()->startOfMonth(), $start->copy()->endOfMonth()];
    }
}
