<?php

namespace App\Http\Controllers\Api\V1\Admin\Exams;

use App\Enums\ExamStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Exams\ExamRequest;
use App\Http\Requests\Exams\ExamStatusRequest;
use App\Http\Resources\Exams\ExamResource;
use App\Services\Exams\ExamScheduleNotifier;
use App\Services\Exams\ExamService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ExamController extends Controller
{
    public function __construct(private readonly ExamService $exams) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return ExamResource::collection($this->exams->paginate(
            $this->filters($request),
            $request->string('search')->toString() ?: null,
            Pagination::perPage($request),
        ));
    }

    public function options(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->exams->options($this->filters($request))]);
    }

    public function store(ExamRequest $request): JsonResponse
    {
        return ExamResource::make($this->exams->create($request->validated(), $request->user()))->response()->setStatusCode(201);
    }

    public function show(int $id): ExamResource
    {
        return ExamResource::make($this->exams->find($id));
    }

    public function update(ExamRequest $request, int $id): ExamResource
    {
        return ExamResource::make($this->exams->update($this->exams->find($id), $request->validated()));
    }

    public function destroy(int $id): Response
    {
        $this->exams->delete($this->exams->find($id));

        return response()->noContent();
    }

    public function status(ExamStatusRequest $request, int $id): ExamResource
    {
        return ExamResource::make($this->exams->setStatus($this->exams->find($id), ExamStatus::from($request->validated('status'))));
    }

    public function emailSchedule(ExamScheduleNotifier $notifier, int $id): JsonResponse
    {
        return response()->json(['data' => $notifier->send($this->exams->find($id))], 202);
    }

    /**
     * @return array<string, mixed>
     */
    private function filters(Request $request): array
    {
        $filters = $request->input('filter', []);

        return is_array($filters) ? $filters : [];
    }
}
