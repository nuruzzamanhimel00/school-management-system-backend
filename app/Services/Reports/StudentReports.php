<?php

namespace App\Services\Reports;

use App\Enums\EnrollmentStatus;
use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Models\Student;
use App\Models\StudentEnrollment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentReports extends ReportGroup
{
    public function definitions(): array
    {
        $statuses = [];

        foreach (StudentStatus::cases() as $status) {
            $statuses[$status->value] = 'reports.values.student_status.'.$status->value;
        }

        return [
            new ReportDefinition('students', 'list', [
                new ReportFilter('academic_session_id', 'session'),
                new ReportFilter('school_class_id', 'class'),
                new ReportFilter('section_id', 'section'),
                new ReportFilter('status', 'select', options: $statuses),
            ], $this->list(...)),
            new ReportDefinition('students', 'class-wise', [new ReportFilter('academic_session_id', 'session')], $this->classWise(...)),
            new ReportDefinition('students', 'admissions', [
                new ReportFilter('from', 'date', required: true),
                new ReportFilter('to', 'date', required: true),
            ], $this->admissions(...)),
        ];
    }

    /**
     * With a session, class or section: the students enrolled there (current session by default).
     * Without any: every student, placed by their current enrollment.
     *
     * @param  array<string, mixed>  $filters
     * @return array{columns: list<array{key: string, label: string, type: string}>, rows: list<array<string, string|int|float|null>>, summary: list<array{label: string, value: string|int|float, type: string}>}
     */
    private function list(array $filters): array
    {
        $sessionId = $this->sessionId($filters);
        $placed = isset($filters['academic_session_id']) || isset($filters['school_class_id']) || isset($filters['section_id']);

        $inSelection = function (Builder|HasMany $query) use ($filters, $sessionId): void {
            if ($sessionId !== null) {
                $query->where('academic_session_id', $sessionId);
            }

            foreach (['school_class_id', 'section_id'] as $column) {
                if (isset($filters[$column])) {
                    $query->where($column, $filters[$column]);
                }
            }
        };

        $students = Student::query()
            ->when(isset($filters['status']), fn (Builder $q) => $q->where('status', $filters['status']))
            ->when($placed, fn (Builder $q) => $q->whereHas('enrollments', $inSelection))
            ->with(['enrollments' => function (HasMany $q) use ($inSelection): void {
                $inSelection($q);
                $q->with(['schoolClass', 'section']);
            }])
            ->get();

        $sorted = $students->sortBy(function (Student $student): array {
            $enrollment = $student->enrollments->first();

            return [$enrollment?->schoolClass->sort_order ?? PHP_INT_MAX, $enrollment?->section->name, $enrollment?->roll_no, $student->name];
        })->values();

        $rows = [];

        foreach ($sorted as $index => $student) {
            $enrollment = $student->enrollments->first();

            $rows[] = [
                'sl' => $index + 1,
                'student_uid' => $student->student_uid,
                'name' => $this->localized($student->name, $student->name_bn),
                'class' => $enrollment === null ? null : $this->localized($enrollment->schoolClass->name, $enrollment->schoolClass->name_bn),
                'section' => $enrollment?->section->name,
                'roll_no' => $enrollment?->roll_no,
                'gender' => __('reports.values.gender.'.$student->gender->value),
                'guardian' => $student->father_name,
                'phone' => $student->emergency_contact_phone,
                'status' => __('reports.values.student_status.'.$student->status->value),
            ];
        }

        return [
            'columns' => [
                $this->column('sl', 'int'), $this->column('student_uid'), $this->column('name'), $this->column('class'),
                $this->column('section'), $this->column('roll_no', 'int'), $this->column('gender'),
                $this->column('guardian'), $this->column('phone'), $this->column('status'),
            ],
            'rows' => $rows,
            'summary' => [
                $this->total('students', $students->count()),
                $this->total('male', $students->where('gender', Gender::Male)->count()),
                $this->total('female', $students->where('gender', Gender::Female)->count()),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{columns: list<array{key: string, label: string, type: string}>, rows: list<array<string, string|int|float|null>>, summary: list<array{label: string, value: string|int|float, type: string}>}
     */
    private function classWise(array $filters): array
    {
        $enrollments = StudentEnrollment::query()
            ->with(['student', 'schoolClass', 'section'])
            ->where('academic_session_id', $this->sessionId($filters))
            ->whereNotIn('status', [EnrollmentStatus::Dropped, EnrollmentStatus::Transferred])
            ->whereHas('student', fn (Builder $q) => $q->whereNull('deleted_at'))
            ->get();

        $sections = $enrollments->groupBy('section_id')
            ->sortBy(fn ($group): string => sprintf('%05d|%s', $group->first()->schoolClass->sort_order, $group->first()->section->name));

        $rows = [];
        $male = 0;
        $female = 0;

        foreach ($sections as $group) {
            $first = $group->first();
            $boys = $group->filter(fn (StudentEnrollment $e): bool => $e->student->gender === Gender::Male)->count();
            $girls = $group->filter(fn (StudentEnrollment $e): bool => $e->student->gender === Gender::Female)->count();
            $male += $boys;
            $female += $girls;

            $rows[] = [
                'class' => $this->localized($first->schoolClass->name, $first->schoolClass->name_bn),
                'section' => $first->section->name,
                'male' => $boys,
                'female' => $girls,
                'other' => $group->count() - $boys - $girls,
                'total' => $group->count(),
            ];
        }

        return [
            'columns' => [
                $this->column('class'), $this->column('section'), $this->column('male', 'int'),
                $this->column('female', 'int'), $this->column('other', 'int'), $this->column('total', 'int'),
            ],
            'rows' => $rows,
            'summary' => [
                $this->total('students', $enrollments->count()),
                $this->total('male', $male),
                $this->total('female', $female),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{columns: list<array{key: string, label: string, type: string}>, rows: list<array<string, string|int|float|null>>, summary: list<array{label: string, value: string|int|float, type: string}>}
     */
    private function admissions(array $filters): array
    {
        $students = Student::query()
            ->whereDate('admission_date', '>=', $filters['from'])
            ->whereDate('admission_date', '<=', $filters['to'])
            ->with(['enrollments.schoolClass', 'enrollments.section'])
            ->orderBy('admission_date')->orderBy('admission_no')
            ->get();

        $rows = [];

        foreach ($students as $student) {
            // Enrollments come newest session first.
            $enrollment = $student->enrollments->first();

            $rows[] = [
                'sl' => count($rows) + 1,
                'admission_date' => $student->admission_date->toDateString(),
                'admission_no' => $student->admission_no,
                'student_uid' => $student->student_uid,
                'name' => $this->localized($student->name, $student->name_bn),
                'class' => $enrollment === null ? null : $this->localized($enrollment->schoolClass->name, $enrollment->schoolClass->name_bn),
                'section' => $enrollment?->section->name,
                'gender' => __('reports.values.gender.'.$student->gender->value),
            ];
        }

        return [
            'columns' => [
                $this->column('sl', 'int'), $this->column('admission_date'), $this->column('admission_no'), $this->column('student_uid'),
                $this->column('name'), $this->column('class'), $this->column('section'), $this->column('gender'),
            ],
            'rows' => $rows,
            'summary' => [$this->total('students', $students->count())],
        ];
    }
}
