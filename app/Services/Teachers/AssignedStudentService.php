<?php

namespace App\Services\Teachers;

use App\Enums\EnrollmentStatus;
use App\Exceptions\DomainException;
use App\Models\AcademicSession;
use App\Models\ClassTeacherAssignment;
use App\Models\StudentEnrollment;
use App\Models\Teacher;
use App\Models\TeacherSubjectAssignment;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * The students a teacher is responsible for (spec §3): active enrolments of the current session in the sections
 * where the teacher is class teacher or teaches a subject.
 */
class AssignedStudentService
{
    /**
     * @return LengthAwarePaginator<int, StudentEnrollment>
     */
    public function paginate(Teacher $teacher, ?int $sectionId, ?string $search, int $perPage): LengthAwarePaginator
    {
        $session = AcademicSession::current();
        $sectionIds = $session === null ? [] : $this->sectionIds($teacher, $session->id);

        if ($sectionId !== null && ! in_array($sectionId, $sectionIds, true)) {
            throw new DomainException(__('messages.not_your_section'), 'not_your_section', 403);
        }

        return StudentEnrollment::query()
            ->with(['student.media', 'schoolClass', 'section.schoolClass', 'section.shift'])
            ->where('academic_session_id', $session?->id)
            ->whereIn('section_id', $sectionId === null ? $sectionIds : [$sectionId])
            ->where('status', EnrollmentStatus::Active->value)
            // The relation includes deleted students (for history), so exclude them here.
            ->whereHas('student', fn (Builder $q) => $q->whereNull('deleted_at'))
            ->when($search !== null && $search !== '', fn (Builder $q) => $q->where(fn (Builder $any) => $any
                ->whereHas('student', fn (Builder $student) => $student
                    ->where(fn (Builder $column) => $column
                        ->where('name', 'like', "%$search%")
                        ->orWhere('name_bn', 'like', "%$search%")
                        ->orWhere('student_uid', 'like', "%$search%")))
                ->when(ctype_digit((string) $search), fn (Builder $roll) => $roll->orWhere('roll_no', (int) $search))))
            ->orderBy('school_class_id')->orderBy('section_id')->orderBy('roll_no')
            ->paginate($perPage);
    }

    /**
     * @return list<int>
     */
    private function sectionIds(Teacher $teacher, int $sessionId): array
    {
        $ids = [];

        foreach ([ClassTeacherAssignment::query(), TeacherSubjectAssignment::query()] as $query) {
            foreach ($query->where('academic_session_id', $sessionId)->where('teacher_id', $teacher->id)->pluck('section_id') as $id) {
                $ids[(int) $id] = (int) $id;
            }
        }

        return array_values($ids);
    }
}
