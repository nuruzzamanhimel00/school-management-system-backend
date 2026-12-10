<?php

namespace App\Services\Reports;

use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Models\AcademicSession;
use App\Models\Section;
use App\Models\StudentAttendance;
use App\Models\StudentEnrollment;
use App\Services\Attendance\AttendanceCalculator;
use App\Services\Attendance\StudentAttendanceService;
use App\Services\Attendance\TeacherAttendanceService;
use Illuminate\Database\Eloquent\Builder;

class AttendanceReports extends ReportGroup
{
    public function __construct(
        private readonly StudentAttendanceService $students,
        private readonly TeacherAttendanceService $teachers,
    ) {}

    public function definitions(): array
    {
        return [
            new ReportDefinition('attendance', 'daily', [
                new ReportFilter('date', 'date', required: true),
                new ReportFilter('school_class_id', 'class'),
            ], $this->daily(...)),
            new ReportDefinition('attendance', 'monthly', [
                new ReportFilter('month', 'month', required: true),
                new ReportFilter('section_id', 'section', required: true),
            ], $this->monthly(...)),
            new ReportDefinition('attendance', 'teachers', [new ReportFilter('month', 'month', required: true)], $this->teacherMonth(...)),
        ];
    }

    /**
     * Daily (not subject-wise) attendance of every section on one date.
     *
     * @param  array<string, mixed>  $filters
     * @return array{columns: list<array{key: string, label: string, type: string}>, rows: list<array<string, string|int|float|null>>, summary: list<array{label: string, value: string|int|float, type: string}>}
     */
    private function daily(array $filters): array
    {
        $session = AcademicSession::query()
            ->whereDate('start_date', '<=', $filters['date'])->whereDate('end_date', '>=', $filters['date'])->first()
            ?? AcademicSession::current();

        $enrollments = StudentEnrollment::query()
            ->with(['schoolClass', 'section'])
            ->where('academic_session_id', $session?->id)
            ->whereNotIn('status', [EnrollmentStatus::Dropped, EnrollmentStatus::Transferred])
            ->whereHas('student', fn (Builder $q) => $q->whereNull('deleted_at'))
            ->when(isset($filters['school_class_id']), fn (Builder $q) => $q->where('school_class_id', $filters['school_class_id']))
            ->get();

        $marks = StudentAttendance::query()
            ->where('academic_session_id', $session?->id)
            ->whereDate('date', $filters['date'])
            ->where('scope_key', StudentAttendance::scopeKey(null))
            ->get()
            ->groupBy('section_id');

        $rows = [];
        $all = [];
        $sections = $enrollments->groupBy('section_id')
            ->sortBy(fn ($group): string => sprintf('%05d|%s', $group->first()->schoolClass->sort_order, $group->first()->section->name));

        foreach ($sections as $sectionId => $group) {
            $first = $group->first();
            $statuses = array_values($marks->get($sectionId, collect())->map(fn (StudentAttendance $r): string => $r->status->value)->all());
            $counts = AttendanceCalculator::counts($statuses);
            array_push($all, ...$statuses);

            $rows[] = [
                'class' => $this->localized($first->schoolClass->name, $first->schoolClass->name_bn),
                'section' => $first->section->name,
                'students' => $group->count(),
            ] + $this->countCells($counts) + [
                'not_marked' => max(0, $group->count() - count($statuses)),
                'percentage' => $statuses === [] ? null : AttendanceCalculator::percentage($counts),
            ];
        }

        $totals = AttendanceCalculator::counts($all);

        return [
            'columns' => [
                $this->column('class'), $this->column('section'), $this->column('students', 'int'), ...$this->countColumns(),
                $this->column('not_marked', 'int'), $this->column('percentage', 'percent'),
            ],
            'rows' => $rows,
            'summary' => [
                $this->total('students', $enrollments->count()),
                $this->total('present', $totals[AttendanceStatus::Present->value]),
                $this->total('absent', $totals[AttendanceStatus::Absent->value]),
                $this->total('percentage', AttendanceCalculator::percentage($totals), 'percent'),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{columns: list<array{key: string, label: string, type: string}>, rows: list<array<string, string|int|float|null>>, summary: list<array{label: string, value: string|int|float, type: string}>}
     */
    private function monthly(array $filters): array
    {
        $month = $this->students->monthly(Section::query()->findOrFail((int) $filters['section_id']), (string) $filters['month'], null);
        $rows = [];

        foreach ($month['students'] as $student) {
            $rows[] = [
                'roll_no' => $student['roll_no'],
                'student_uid' => $student['student_uid'],
                'name' => $this->localized($student['name'], $student['name_bn']),
            ] + $this->countCells($student['counts']) + ['percentage' => $student['percentage']];
        }

        return [
            'columns' => [
                $this->column('roll_no', 'int'), $this->column('student_uid'), $this->column('name'),
                ...$this->countColumns(), $this->column('percentage', 'percent'),
            ],
            'rows' => $rows,
            'summary' => [
                $this->total('days', count($month['days'])),
                $this->total('students', count($rows)),
                $this->total('percentage', $month['percentage'], 'percent'),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{columns: list<array{key: string, label: string, type: string}>, rows: list<array<string, string|int|float|null>>, summary: list<array{label: string, value: string|int|float, type: string}>}
     */
    private function teacherMonth(array $filters): array
    {
        $month = $this->teachers->monthly((string) $filters['month']);
        $rows = [];

        foreach ($month['teachers'] as $teacher) {
            $rows[] = [
                'employee_id' => $teacher['employee_id'],
                'name' => $this->localized($teacher['name'], $teacher['name_bn']),
            ] + $this->countCells($teacher['counts']) + [
                'late_minutes' => $teacher['late_minutes'],
                'early_leave_minutes' => $teacher['early_leave_minutes'],
                'percentage' => $teacher['percentage'],
            ];
        }

        return [
            'columns' => [
                $this->column('employee_id'), $this->column('name'), ...$this->countColumns(),
                $this->column('late_minutes', 'int'), $this->column('early_leave_minutes', 'int'), $this->column('percentage', 'percent'),
            ],
            'rows' => $rows,
            'summary' => [
                $this->total('days', count($month['days'])),
                $this->total('teachers', count($rows)),
            ],
        ];
    }

    /**
     * @return list<array{key: string, label: string, type: string}>
     */
    private function countColumns(): array
    {
        return array_map(fn (AttendanceStatus $status): array => $this->column($status->value, 'int'), AttendanceStatus::cases());
    }

    /**
     * @param  array<string, int>  $counts
     * @return array<string, int>
     */
    private function countCells(array $counts): array
    {
        $cells = [];

        foreach (AttendanceStatus::cases() as $status) {
            $cells[$status->value] = $counts[$status->value] ?? 0;
        }

        return $cells;
    }
}
