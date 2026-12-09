<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Enums\LeaveStatus;
use App\Http\Resources\Teachers\TeacherResource;
use App\Models\AcademicSession;
use App\Models\ClassRoutine;
use App\Models\LeaveApplication;
use App\Models\TeacherSubjectAssignment;
use App\Services\Routine\TeacherRoutineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends TeacherPanelController
{
    public function __construct(private readonly TeacherRoutineService $routines) {}

    public function summary(Request $request): JsonResponse
    {
        $teacher = $this->teacher($request);
        $session = AcademicSession::current();

        $sectionIds = collect();
        $subjectCount = 0;

        if ($session !== null) {
            $sectionIds = ClassRoutine::query()->where('academic_session_id', $session->id)->where('teacher_id', $teacher->id)->pluck('section_id')
                ->merge(TeacherSubjectAssignment::query()->where('academic_session_id', $session->id)->where('teacher_id', $teacher->id)->pluck('section_id'))
                ->unique();

            $subjectCount = TeacherSubjectAssignment::query()->where('academic_session_id', $session->id)->where('teacher_id', $teacher->id)->distinct('subject_id')->count('subject_id');
        }

        return response()->json(['data' => [
            'teacher' => TeacherResource::brief($teacher),
            'session' => $session ? ['id' => $session->id, 'name' => $session->name] : null,
            'counts' => [
                'sections' => $sectionIds->count(),
                'subjects' => $subjectCount,
                'pending_leaves' => LeaveApplication::query()->where('applicant_user_id', $teacher->user_id)->where('status', LeaveStatus::Pending->value)->count(),
            ],
            'today' => $this->routines->today($teacher),
        ]]);
    }
}
