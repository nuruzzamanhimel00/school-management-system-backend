<?php

namespace App\Http\Controllers\Api\V1\Admin\Exams;

use App\Http\Controllers\Controller;
use App\Http\Requests\Exams\MarkSheetRequest;
use App\Http\Requests\Exams\SaveMarksRequest;
use App\Services\Exams\MarkService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MarkController extends Controller
{
    use MarkResponses;

    public function __construct(private readonly MarkService $marks) {}

    public function exams(): JsonResponse
    {
        return response()->json(['data' => $this->marks->exams()]);
    }

    public function papers(Request $request): JsonResponse
    {
        $data = $request->validate(['exam_id' => ['required', 'integer']]);

        return $this->papersResponse($request, $this->marks->papers((int) $data['exam_id']));
    }

    public function grid(MarkSheetRequest $request): JsonResponse
    {
        return $this->show($request, (int) $request->validated('exam_subject_id'), (int) $request->validated('section_id'));
    }

    public function save(SaveMarksRequest $request): JsonResponse
    {
        $data = $request->validated();
        $this->marks->save((int) $data['exam_subject_id'], (int) $data['section_id'], $data['marks'], (bool) ($data['submit'] ?? false), $request->user());

        return $this->show($request, (int) $data['exam_subject_id'], (int) $data['section_id']);
    }

    public function verify(MarkSheetRequest $request): JsonResponse
    {
        [$paper, $section] = $this->target($request);
        $this->marks->verify($paper, $section, $request->user());

        return $this->show($request, $paper, $section);
    }

    public function approve(MarkSheetRequest $request): JsonResponse
    {
        [$paper, $section] = $this->target($request);
        $this->marks->approve($paper, $section, $request->user());

        return $this->show($request, $paper, $section);
    }

    public function reopen(MarkSheetRequest $request): JsonResponse
    {
        [$paper, $section] = $this->target($request);
        $this->marks->reopen($paper, $section);

        return $this->show($request, $paper, $section);
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function target(MarkSheetRequest $request): array
    {
        return [(int) $request->validated('exam_subject_id'), (int) $request->validated('section_id')];
    }

    private function show(Request $request, int $examSubjectId, int $sectionId): JsonResponse
    {
        return $this->gridResponse($request, $this->marks->grid($examSubjectId, $sectionId, $request->user()));
    }
}
