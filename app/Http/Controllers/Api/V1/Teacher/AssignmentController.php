<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Http\Resources\Academic\SectionBrief;
use App\Models\AcademicSession;
use App\Models\ClassTeacherAssignment;
use App\Models\TeacherSubjectAssignment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Assigned classes / subjects / sections" for the signed-in teacher in the current (or requested) session.
 */
class AssignmentController extends TeacherPanelController
{
    public function index(Request $request): JsonResponse
    {
        $teacher = $this->teacher($request);
        $session = $request->filled('academic_session_id')
            ? AcademicSession::query()->find($request->integer('academic_session_id'))
            : AcademicSession::current();

        if ($session === null) {
            return response()->json(['data' => ['session' => null, 'sections' => []]]);
        }

        $classTeacher = ClassTeacherAssignment::query()->with(['section.schoolClass', 'section.shift'])
            ->where('academic_session_id', $session->id)->where('teacher_id', $teacher->id)->get();

        $subjects = TeacherSubjectAssignment::query()->with(['section.schoolClass', 'section.shift', 'subject'])
            ->where('academic_session_id', $session->id)->where('teacher_id', $teacher->id)->get();

        $sections = [];

        foreach ($classTeacher as $assignment) {
            $sections[$assignment->section_id] = ['section' => SectionBrief::make($assignment->section), 'is_class_teacher' => true, 'subjects' => []];
        }

        foreach ($subjects as $assignment) {
            $sections[$assignment->section_id] ??= ['section' => SectionBrief::make($assignment->section), 'is_class_teacher' => false, 'subjects' => []];
            $sections[$assignment->section_id]['subjects'][] = [
                'id' => $assignment->subject->id,
                'name' => $assignment->subject->name,
                'name_bn' => $assignment->subject->name_bn,
                'code' => $assignment->subject->code,
            ];
        }

        return response()->json(['data' => [
            'session' => ['id' => $session->id, 'name' => $session->name],
            'sections' => array_values($sections),
        ]]);
    }
}
