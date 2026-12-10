<?php

namespace App\Http\Resources\Engagement;

use App\Http\Resources\Academic\SectionBrief;
use App\Http\Resources\Teachers\LeaveApplicationResource;
use App\Models\AcademicSession;
use App\Models\Student;
use Illuminate\Http\Request;

class StudentLeaveResource extends LeaveApplicationResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'student' => $this->resource->student ? $this->studentBrief($this->resource->student) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function studentBrief(Student $student): array
    {
        $enrollment = $student->enrollments->firstWhere('academic_session_id', AcademicSession::current()?->id) ?? $student->enrollments->first();

        return [
            'id' => $student->id,
            'name' => $student->name,
            'name_bn' => $student->name_bn,
            'roll_no' => $enrollment?->roll_no,
            'section' => $enrollment ? SectionBrief::make($enrollment->section) : null,
        ];
    }
}
