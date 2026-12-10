<?php

namespace App\Http\Controllers\Api\V1\OnlineExams\Concerns;

use App\Http\Requests\OnlineExams\QuestionCategoryRequest;
use App\Http\Requests\OnlineExams\QuestionRequest;
use App\Http\Resources\OnlineExams\QuestionCategoryResource;
use App\Http\Resources\OnlineExams\QuestionResource;
use App\Models\Teacher;
use App\Models\User;
use App\Services\OnlineExams\QuestionBankService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Shared by the admin and teacher panels. `actingTeacher()` is null for admins (everything) and the signed-in
 * teacher in the teacher panel (their classes and subjects; changes only to their own records).
 */
trait ManagesQuestionBank
{
    abstract protected function actingTeacher(Request $request): ?Teacher;

    public function options(Request $request, QuestionBankService $bank): JsonResponse
    {
        return response()->json(['data' => ['classes' => $bank->formOptions($this->actingTeacher($request))]]);
    }

    public function categories(Request $request, QuestionBankService $bank): AnonymousResourceCollection
    {
        return QuestionCategoryResource::collection($bank->categories($this->actingTeacher($request)));
    }

    public function storeCategory(QuestionCategoryRequest $request, QuestionBankService $bank): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return QuestionCategoryResource::make($bank->saveCategory(null, $request->validated(), $this->actingTeacher($request), $actor))
            ->response()->setStatusCode(201);
    }

    public function updateCategory(QuestionCategoryRequest $request, QuestionBankService $bank, int $id): QuestionCategoryResource
    {
        /** @var User $actor */
        $actor = $request->user();
        $teacher = $this->actingTeacher($request);

        return QuestionCategoryResource::make($bank->saveCategory($bank->category($id, $teacher), $request->validated(), $teacher, $actor));
    }

    public function destroyCategory(Request $request, QuestionBankService $bank, int $id): Response
    {
        $teacher = $this->actingTeacher($request);
        $bank->deleteCategory($bank->category($id, $teacher), $teacher);

        return response()->noContent();
    }

    public function index(Request $request, QuestionBankService $bank): AnonymousResourceCollection
    {
        $filters = $request->input('filter', []);

        return QuestionResource::collection($bank->paginate(
            is_array($filters) ? $filters : [],
            $request->string('search')->toString() ?: null,
            Pagination::perPage($request),
            $this->actingTeacher($request),
        ));
    }

    public function store(QuestionRequest $request, QuestionBankService $bank): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return QuestionResource::make($bank->create($request->validated(), $this->actingTeacher($request), $actor))->response()->setStatusCode(201);
    }

    public function show(Request $request, QuestionBankService $bank, int $id): QuestionResource
    {
        return QuestionResource::make($bank->find($id, $this->actingTeacher($request)));
    }

    public function update(QuestionRequest $request, QuestionBankService $bank, int $id): QuestionResource
    {
        $teacher = $this->actingTeacher($request);

        return QuestionResource::make($bank->update($bank->find($id, $teacher), $request->validated(), $teacher));
    }

    public function destroy(Request $request, QuestionBankService $bank, int $id): Response
    {
        $teacher = $this->actingTeacher($request);
        $bank->delete($bank->find($id, $teacher), $teacher);

        return response()->noContent();
    }
}
