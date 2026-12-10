<?php

namespace App\Http\Controllers\Api\V1\Admin\Exams;

use App\Http\Resources\Academic\SectionBrief;
use App\Http\Resources\Exams\ExamSubjectResource;
use App\Models\Exam;
use App\Models\ExamSubject;
use App\Models\Section;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * JSON shapes of the marks screens, shared by the admin and teacher controllers.
 */
trait MarkResponses
{
    /**
     * @param  list<array{exam_subject: ExamSubject, section: Section, candidates: int, entered: int, status: string}>  $rows
     */
    protected function papersResponse(Request $request, array $rows): JsonResponse
    {
        return response()->json(['data' => array_map(fn (array $row): array => [
            'exam_subject' => ExamSubjectResource::make($row['exam_subject'])->resolve($request),
            'section' => SectionBrief::make($row['section']),
            'candidates' => $row['candidates'],
            'entered' => $row['entered'],
            'status' => $row['status'],
        ], $rows)]);
    }

    /**
     * @param  array{exam: Exam, exam_subject: ExamSubject, section: Section, status: string, can_edit: bool, students: list<array<string, mixed>>}  $grid
     */
    protected function gridResponse(Request $request, array $grid): JsonResponse
    {
        $exam = $grid['exam'];

        return response()->json(['data' => [
            'exam' => ['id' => $exam->id, 'name' => $exam->name, 'name_bn' => $exam->name_bn, 'status' => $exam->status->value],
            'exam_subject' => ExamSubjectResource::make($grid['exam_subject'])->resolve($request),
            'section' => SectionBrief::make($grid['section']),
            'status' => $grid['status'],
            'can_edit' => $grid['can_edit'],
            'students' => $grid['students'],
        ]]);
    }
}
