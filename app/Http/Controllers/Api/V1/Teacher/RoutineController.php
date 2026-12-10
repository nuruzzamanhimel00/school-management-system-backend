<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Services\Routine\RoutineService;
use App\Services\Routine\TeacherRoutineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class RoutineController extends TeacherPanelController
{
    public function __construct(private readonly TeacherRoutineService $routines) {}

    /**
     * The signed-in teacher's week (Saturday–Friday) containing `?date=` (default today).
     */
    public function week(Request $request): JsonResponse
    {
        $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);
        $date = $request->filled('date') ? Carbon::parse($request->string('date')->toString()) : now();
        $week = $this->routines->week($this->teacher($request), $date);

        return response()->json(['data' => [
            'session' => $week['session'] ? ['id' => $week['session']->id, 'name' => $week['session']->name] : null,
            'week_start' => $week['week_start'],
            'week_end' => $week['week_end'],
            'days' => RoutineService::days(array_column($week['items'], 'day_of_week')),
            'items' => $week['items'],
        ]]);
    }
}
