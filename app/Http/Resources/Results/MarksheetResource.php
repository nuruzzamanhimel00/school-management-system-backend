<?php

namespace App\Http\Resources\Results;

use App\Models\ExamMark;
use App\Models\ExamResult;
use App\Models\ExamResultSubject;
use Illuminate\Http\Request;

/**
 * ResultBrief plus every paper with its mark components.
 *
 * @mixin ExamResult
 */
class MarksheetResource extends ResultBriefResource
{
    private const COMPONENTS = ['written', 'mcq', 'practical', 'viva', 'assignment', 'attendance'];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->resource->loadMissing(['exam.academicSession', 'subjects.subject']);

        $marks = ExamMark::query()->with('examSubject')
            ->where('exam_id', $this->exam_id)->where('student_enrollment_id', $this->student_enrollment_id)
            ->get()
            ->keyBy(fn (ExamMark $mark): int => $mark->examSubject->subject_id);

        $session = $this->exam->academicSession;

        return parent::toArray($request) + [
            'academic_session' => ['id' => $session->id, 'name' => $session->name],
            'subjects' => $this->subjects->sortBy([['is_optional', 'asc'], ['id', 'asc']])->values()
                ->map(function (ExamResultSubject $row) use ($marks): array {
                    $mark = $marks->get($row->subject_id);
                    $components = [];

                    foreach (self::COMPONENTS as $component) {
                        $components[$component] = $mark?->getAttribute($component);
                    }

                    return [
                        'subject' => ['id' => $row->subject->id, 'name' => $row->subject->name, 'name_bn' => $row->subject->name_bn, 'code' => $row->subject->code],
                        'is_optional' => $row->is_optional,
                        'is_absent' => $row->is_absent,
                        'full_marks' => $row->full_marks,
                        'total_marks' => $row->total_marks,
                        'components' => $components,
                        'grade' => $row->grade,
                        'grade_point' => $row->grade_point,
                        'is_pass' => $row->is_pass,
                    ];
                }),
            'institution' => InstitutionBrief::make(),
        ];
    }
}
