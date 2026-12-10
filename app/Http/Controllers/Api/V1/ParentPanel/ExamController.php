<?php

namespace App\Http\Controllers\Api\V1\ParentPanel;

use App\Services\Exams\ExamRoutineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A child's exam routine and seat, exactly as the child sees it.
 */
class ExamController extends ParentPanelController
{
    public function __construct(private readonly ExamRoutineService $routine) {}

    public function index(Request $request, int $child): JsonResponse
    {
        return response()->json(['data' => $this->routine->forStudent($this->child($request, $child))]);
    }
}
