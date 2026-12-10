<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Http\Controllers\Api\V1\Admin\Results\ResultController as AdminResultController;
use App\Http\Resources\Results\ResultBriefResource;
use App\Models\Exam;
use App\Services\Results\ResultService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Published results of the sections the signed-in teacher is assigned to.
 */
class ResultController extends TeacherPanelController
{
    public function __construct(private readonly ResultService $results) {}

    public function exams(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->results->teacherExams($this->teacher($request))
            ->map(fn (Exam $exam): array => AdminResultController::exam($exam))]);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate(['exam_id' => ['required', 'integer'], 'section_id' => ['nullable', 'integer']]);

        return ResultBriefResource::collection($this->results->teacherResults(
            $this->teacher($request),
            (int) $data['exam_id'],
            isset($data['section_id']) ? (int) $data['section_id'] : null,
        ));
    }
}
