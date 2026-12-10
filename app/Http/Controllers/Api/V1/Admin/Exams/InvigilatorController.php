<?php

namespace App\Http\Controllers\Api\V1\Admin\Exams;

use App\Http\Controllers\Controller;
use App\Http\Requests\Exams\InvigilatorRequest;
use App\Http\Resources\Exams\InvigilatorResource;
use App\Services\Exams\ExamService;
use App\Services\Exams\InvigilatorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class InvigilatorController extends Controller
{
    public function __construct(
        private readonly ExamService $exams,
        private readonly InvigilatorService $invigilators,
    ) {}

    public function index(int $id): AnonymousResourceCollection
    {
        return InvigilatorResource::collection($this->invigilators->list($this->exams->find($id)));
    }

    public function store(InvigilatorRequest $request, int $id): JsonResponse
    {
        return InvigilatorResource::make($this->invigilators->create($this->exams->find($id), $request->validated()))
            ->response()->setStatusCode(201);
    }

    public function destroy(int $id, int $invigilator): Response
    {
        $this->invigilators->delete($this->exams->find($id), $invigilator);

        return response()->noContent();
    }
}
