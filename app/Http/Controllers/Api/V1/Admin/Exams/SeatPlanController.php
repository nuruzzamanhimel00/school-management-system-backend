<?php

namespace App\Http\Controllers\Api\V1\Admin\Exams;

use App\Http\Controllers\Controller;
use App\Http\Requests\Exams\SeatPlanRequest;
use App\Services\Exams\ExamService;
use App\Services\Exams\SeatPlanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SeatPlanController extends Controller
{
    public function __construct(
        private readonly ExamService $exams,
        private readonly SeatPlanService $seats,
    ) {}

    public function index(Request $request, int $id): JsonResponse
    {
        $classroomId = $request->integer('classroom_id');

        return response()->json(['data' => $this->seats->list($this->exams->find($id), $classroomId ?: null)]);
    }

    public function generate(SeatPlanRequest $request, int $id): JsonResponse
    {
        $data = $request->validated();

        return response()->json(['data' => $this->seats->generate(
            $this->exams->find($id),
            array_values(array_map(intval(...), $data['school_class_ids'])),
            array_values(array_map(intval(...), $data['classroom_ids'])),
        )]);
    }

    public function destroy(int $id): Response
    {
        $this->seats->clear($this->exams->find($id));

        return response()->noContent();
    }
}
