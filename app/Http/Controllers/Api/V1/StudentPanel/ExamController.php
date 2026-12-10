<?php

namespace App\Http\Controllers\Api\V1\StudentPanel;

use App\Http\Controllers\Api\V1\StudentPanelController;
use App\Services\Exams\ExamRoutineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The student's exam routine and seat.
 */
class ExamController extends StudentPanelController
{
    public function __construct(private readonly ExamRoutineService $routine) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->routine->forStudent($this->student($request))]);
    }
}
