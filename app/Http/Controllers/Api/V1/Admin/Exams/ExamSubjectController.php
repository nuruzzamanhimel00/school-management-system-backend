<?php

namespace App\Http\Controllers\Api\V1\Admin\Exams;

use App\Http\Controllers\Controller;
use App\Http\Requests\Exams\ExamSubjectsRequest;
use App\Http\Resources\Exams\ExamSubjectResource;
use App\Services\Exams\ExamService;
use App\Services\Exams\ExamSubjectService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ExamSubjectController extends Controller
{
    public function __construct(
        private readonly ExamService $exams,
        private readonly ExamSubjectService $subjects,
    ) {}

    public function index(Request $request, int $id): AnonymousResourceCollection
    {
        $classId = $request->integer('filter.school_class_id');

        return ExamSubjectResource::collection($this->subjects->list($this->exams->find($id), $classId ?: null));
    }

    public function defaults(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['school_class_id' => ['required', 'integer']]);

        return response()->json(['data' => $this->subjects->defaults($this->exams->find($id), (int) $data['school_class_id'])]);
    }

    public function update(ExamSubjectsRequest $request, int $id): AnonymousResourceCollection
    {
        $data = $request->validated();

        return ExamSubjectResource::collection($this->subjects->replace(
            $this->exams->find($id),
            (int) $data['school_class_id'],
            array_values($data['subjects']),
        ));
    }
}
