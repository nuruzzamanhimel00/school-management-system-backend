<?php

namespace App\Http\Controllers\Api\V1\OnlineExams\Concerns;

use App\Http\Requests\OnlineExams\ExamQuestionsRequest;
use App\Http\Requests\OnlineExams\GradeAttemptRequest;
use App\Http\Requests\OnlineExams\OnlineExamRequest;
use App\Http\Resources\OnlineExams\OnlineExamResource;
use App\Models\Teacher;
use App\Models\User;
use App\Services\OnlineExams\AttemptService;
use App\Services\OnlineExams\OnlineExamService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Shared by the admin and teacher panels. `actingTeacher()` is null for admins.
 */
trait ManagesOnlineExams
{
    abstract protected function actingTeacher(Request $request): ?Teacher;

    public function index(Request $request, OnlineExamService $exams): AnonymousResourceCollection
    {
        $filters = $request->input('filter', []);

        return OnlineExamResource::collection($exams->paginate(
            is_array($filters) ? $filters : [],
            $request->string('search')->toString() ?: null,
            Pagination::perPage($request),
            $this->actingTeacher($request),
        ));
    }

    public function store(OnlineExamRequest $request, OnlineExamService $exams): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return OnlineExamResource::make($exams->create($request->validated(), $this->actingTeacher($request), $actor))->response()->setStatusCode(201);
    }

    public function show(Request $request, OnlineExamService $exams, int $id): OnlineExamResource
    {
        return OnlineExamResource::make($exams->detail($id, $this->actingTeacher($request)));
    }

    public function update(OnlineExamRequest $request, OnlineExamService $exams, int $id): OnlineExamResource
    {
        $teacher = $this->actingTeacher($request);

        return OnlineExamResource::make($exams->update($exams->find($id, $teacher), $request->validated(), $teacher));
    }

    public function destroy(Request $request, OnlineExamService $exams, int $id): Response
    {
        $teacher = $this->actingTeacher($request);
        $exams->delete($exams->find($id, $teacher), $teacher);

        return response()->noContent();
    }

    public function questions(ExamQuestionsRequest $request, OnlineExamService $exams, int $id): OnlineExamResource
    {
        $teacher = $this->actingTeacher($request);

        return OnlineExamResource::make($exams->setQuestions($exams->find($id, $teacher), array_values($request->validated('questions') ?? []), $teacher));
    }

    public function publish(Request $request, OnlineExamService $exams, int $id): OnlineExamResource
    {
        $teacher = $this->actingTeacher($request);

        return OnlineExamResource::make($exams->publish($exams->find($id, $teacher), $teacher));
    }

    public function unpublish(Request $request, OnlineExamService $exams, int $id): OnlineExamResource
    {
        $teacher = $this->actingTeacher($request);

        return OnlineExamResource::make($exams->unpublish($exams->find($id, $teacher), $teacher));
    }

    public function close(Request $request, OnlineExamService $exams, int $id): OnlineExamResource
    {
        $teacher = $this->actingTeacher($request);

        return OnlineExamResource::make($exams->close($exams->find($id, $teacher), $teacher));
    }

    public function attempts(Request $request, OnlineExamService $exams, AttemptService $attempts, int $id): JsonResponse
    {
        $teacher = $this->actingTeacher($request);

        return response()->json(['data' => $attempts->attempts($exams->find($id, $teacher), $teacher)]);
    }

    public function attempt(Request $request, OnlineExamService $exams, AttemptService $attempts, int $id, int $attempt): JsonResponse
    {
        $teacher = $this->actingTeacher($request);

        return response()->json(['data' => $attempts->attemptDetail($exams->find($id, $teacher), $attempt, $teacher)]);
    }

    public function grade(GradeAttemptRequest $request, OnlineExamService $exams, AttemptService $attempts, int $id, int $attempt): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $teacher = $this->actingTeacher($request);

        return response()->json(['data' => $attempts->grade(
            $exams->find($id, $teacher),
            $attempt,
            array_values($request->validated('answers')),
            $teacher,
            $actor,
        )]);
    }
}
