<?php

namespace App\Services\Reports;

use App\Models\ClassTeacherAssignment;
use App\Models\Section;
use App\Models\Teacher;
use App\Models\TeacherSubjectAssignment;

class TeacherReports extends ReportGroup
{
    public function definitions(): array
    {
        return [
            new ReportDefinition('teachers', 'list', [], $this->list(...)),
            new ReportDefinition('teachers', 'assignments', [new ReportFilter('academic_session_id', 'session')], $this->assignments(...)),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{columns: list<array{key: string, label: string, type: string}>, rows: list<array<string, string|int|float|null>>, summary: list<array{label: string, value: string|int|float, type: string}>}
     */
    private function list(array $filters): array
    {
        $teachers = Teacher::query()->with('user')->orderBy('employee_id')->get();
        $rows = [];

        foreach ($teachers as $teacher) {
            $rows[] = [
                'employee_id' => $teacher->employee_id,
                'name' => $this->localized($teacher->user->name, $teacher->name_bn),
                'designation' => $teacher->designation,
                'department' => $teacher->department,
                'type' => __('reports.values.teacher_type.'.$teacher->teacher_type->value),
                'phone' => $teacher->phone,
                'joining_date' => $teacher->joining_date->toDateString(),
                'status' => __('reports.values.employment_status.'.$teacher->employment_status->value),
            ];
        }

        return [
            'columns' => [
                $this->column('employee_id'), $this->column('name'), $this->column('designation'), $this->column('department'),
                $this->column('type'), $this->column('phone'), $this->column('joining_date'), $this->column('status'),
            ],
            'rows' => $rows,
            'summary' => [$this->total('teachers', $teachers->count())],
        ];
    }

    /**
     * Subject and class teacher assignments of one session.
     *
     * @param  array<string, mixed>  $filters
     * @return array{columns: list<array{key: string, label: string, type: string}>, rows: list<array<string, string|int|float|null>>, summary: list<array{label: string, value: string|int|float, type: string}>}
     */
    private function assignments(array $filters): array
    {
        $sessionId = $this->sessionId($filters);
        $with = ['teacher.user', 'section.schoolClass'];
        $entries = [];

        foreach (ClassTeacherAssignment::query()->with($with)->where('academic_session_id', $sessionId)->get() as $assignment) {
            $entries[] = $this->assignment($assignment->teacher, $assignment->section, __('reports.values.class_teacher'), null);
        }

        foreach (TeacherSubjectAssignment::query()->with([...$with, 'subject'])->where('academic_session_id', $sessionId)->get() as $assignment) {
            $subject = $this->localized($assignment->subject->name, $assignment->subject->name_bn);
            $entries[] = $this->assignment($assignment->teacher, $assignment->section, __('reports.values.subject_teacher'), $subject);
        }

        usort($entries, fn (array $a, array $b): int => $a['order'] <=> $b['order']);
        $rows = array_column($entries, 'row');

        return [
            'columns' => [
                $this->column('employee_id'), $this->column('name'), $this->column('class'),
                $this->column('section'), $this->column('role'), $this->column('subject'),
            ],
            'rows' => $rows,
            'summary' => [
                $this->total('teachers', count(array_unique(array_column($rows, 'employee_id')))),
                $this->total('assignments', count($rows)),
            ],
        ];
    }

    /**
     * @return array{order: array<int, string|int|null>, row: array<string, string|null>}
     */
    private function assignment(Teacher $teacher, Section $section, string $role, ?string $subject): array
    {
        $class = $section->schoolClass;

        return [
            'order' => [$teacher->employee_id, $class->sort_order, $section->name, $subject],
            'row' => [
                'employee_id' => $teacher->employee_id,
                'name' => $this->localized($teacher->user->name, $teacher->name_bn),
                'class' => $this->localized($class->name, $class->name_bn),
                'section' => $section->name,
                'role' => $role,
                'subject' => $subject,
            ],
        ];
    }
}
