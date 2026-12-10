<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Http\Controllers\Api\V1\Admin\Exams\MarkResponses;
use App\Http\Requests\Exams\MarkSheetRequest;
use App\Http\Requests\Exams\SaveMarksRequest;
use App\Services\Exams\MarkService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Marks entry for the teacher's own subjects and sections.
 */
class MarkController extends TeacherPanelController
{
    use MarkResponses;

    public function __construct(private readonly MarkService $marks) {}

    public function exams(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->marks->exams($this->teacher($request))]);
    }

    public function papers(Request $request): JsonResponse
    {
        $data = $request->validate(['exam_id' => ['required', 'integer']]);

        return $this->papersResponse($request, $this->marks->papers((int) $data['exam_id'], $this->teacher($request)));
    }

    public function grid(MarkSheetRequest $request): JsonResponse
    {
        return $this->gridResponse($request, $this->marks->grid(
            (int) $request->validated('exam_subject_id'),
            (int) $request->validated('section_id'),
            $request->user(),
            $this->teacher($request),
        ));
    }

    public function save(SaveMarksRequest $request): JsonResponse
    {
        $data = $request->validated();
        $teacher = $this->teacher($request);
        $this->marks->save((int) $data['exam_subject_id'], (int) $data['section_id'], $data['marks'], (bool) ($data['submit'] ?? false), $request->user(), $teacher);

        return $this->gridResponse($request, $this->marks->grid((int) $data['exam_subject_id'], (int) $data['section_id'], $request->user(), $teacher));
    }
}
