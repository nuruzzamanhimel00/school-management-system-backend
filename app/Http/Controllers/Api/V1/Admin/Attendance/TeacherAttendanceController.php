<?php

namespace App\Http\Controllers\Api\V1\Admin\Attendance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\MarkTeacherAttendanceRequest;
use App\Models\User;
use App\Services\Attendance\TeacherAttendanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class TeacherAttendanceController extends Controller
{
    public function __construct(private readonly TeacherAttendanceService $attendance) {}

    public function sheet(Request $request): JsonResponse
    {
        $data = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);

        return response()->json(['data' => $this->attendance->sheet(isset($data['date']) ? Carbon::parse($data['date']) : now())]);
    }

    public function store(MarkTeacherAttendanceRequest $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validated();

        return response()->json(['data' => $this->attendance->mark(Carbon::parse($data['date']), $data['entries'], $actor)]);
    }

    public function monthly(Request $request): JsonResponse
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);

        return response()->json(['data' => $this->attendance->monthly($data['month'])]);
    }
}
