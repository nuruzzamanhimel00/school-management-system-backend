<?php

namespace App\Services\Reports;

use App\Enums\ResultOutcome;
use App\Models\Exam;
use App\Models\ExamResult;
use App\Services\Results\ResultService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ExamReports extends ReportGroup
{
    public function __construct(private readonly ResultService $results) {}

    public function definitions(): array
    {
        $filters = [
            new ReportFilter('exam_id', 'exam', required: true),
            new ReportFilter('school_class_id', 'class', required: true),
            new ReportFilter('section_id', 'section'),
        ];

        return [
            new ReportDefinition('exams', 'results', $filters, $this->sheet(...)),
            new ReportDefinition('exams', 'merit-list', $filters, $this->meritList(...)),
        ];
    }

    /**
     * Every processed result of the class, with its publication status.
     *
     * @param  array<string, mixed>  $filters
     * @return array{columns: list<array{key: string, label: string, type: string}>, rows: list<array<string, string|int|float|null>>, summary: list<array{label: string, value: string|int|float, type: string}>}
     */
    private function sheet(array $filters): array
    {
        $results = ExamResult::query()->with(ResultService::BRIEF)
            ->where('exam_id', $filters['exam_id'])->where('school_class_id', $filters['school_class_id'])
            ->when(isset($filters['section_id']), fn (Builder $q) => $q->where('section_id', $filters['section_id']))
            ->get()
            ->sortBy(fn (ExamResult $r): array => [$r->section->name, $r->enrollment->roll_no])
            ->values();

        $rows = [];

        foreach ($results as $result) {
            $rows[] = $this->row($result) + [
                'result' => $this->text('reports.values.outcome.'.$result->result_status->value),
                'position' => isset($filters['section_id']) ? $result->section_position : $result->class_position,
                'status' => $this->text('reports.values.result_status.'.$result->status->value),
            ];
        }

        $passed = $this->outcomes($results, ResultOutcome::Pass);

        return [
            'columns' => [
                $this->column('roll_no', 'int'), $this->column('student_uid'), $this->column('name'), $this->column('section'),
                $this->column('total_marks', 'decimal'), $this->column('gpa', 'decimal'), $this->column('grade'),
                $this->column('result'), $this->column('position', 'int'), $this->column('status'),
            ],
            'rows' => $rows,
            'summary' => [
                $this->total('students', $results->count()),
                $this->total('passed', $passed),
                $this->total('failed', $this->outcomes($results, ResultOutcome::Fail)),
                $this->total('absent_students', $this->outcomes($results, ResultOutcome::Absent)),
                $this->total('pass_rate', $results->isEmpty() ? 0.0 : round($passed / $results->count() * 100, 2), 'percent'),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{columns: list<array{key: string, label: string, type: string}>, rows: list<array<string, string|int|float|null>>, summary: list<array{label: string, value: string|int|float, type: string}>}
     */
    private function meritList(array $filters): array
    {
        $sectionId = isset($filters['section_id']) ? (int) $filters['section_id'] : null;
        $list = $this->results->meritList(Exam::query()->findOrFail((int) $filters['exam_id']), (int) $filters['school_class_id'], $sectionId, null);
        $rows = [];

        foreach ($list as $result) {
            $rows[] = ['position' => $sectionId !== null ? $result->section_position : $result->class_position] + $this->row($result);
        }

        return [
            'columns' => [
                $this->column('position', 'int'), $this->column('roll_no', 'int'), $this->column('student_uid'), $this->column('name'),
                $this->column('section'), $this->column('total_marks', 'decimal'), $this->column('gpa', 'decimal'), $this->column('grade'),
            ],
            'rows' => $rows,
            'summary' => [$this->total('students', $list->count())],
        ];
    }

    /**
     * @return array<string, string|int|null>
     */
    private function row(ExamResult $result): array
    {
        return [
            'roll_no' => $result->enrollment->roll_no,
            'student_uid' => $result->student->student_uid,
            'name' => $this->localized($result->student->name, $result->student->name_bn),
            'section' => $result->section->name,
            'total_marks' => $result->total_marks,
            'gpa' => $result->gpa,
            'grade' => $result->grade,
        ];
    }

    /**
     * @param  Collection<int, ExamResult>  $results
     */
    private function outcomes(Collection $results, ResultOutcome $outcome): int
    {
        return $results->filter(fn (ExamResult $r): bool => $r->result_status === $outcome)->count();
    }
}
