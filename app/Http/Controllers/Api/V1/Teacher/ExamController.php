<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Services\Exams\ExamRoutineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The teacher's invigilation duties.
 */
class ExamController extends TeacherPanelController
{
    public function __construct(private readonly ExamRoutineService $routine) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->routine->dutiesFor($this->teacher($request))]);
    }
}
