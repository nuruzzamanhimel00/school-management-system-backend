<?php

namespace App\Services\Engagement;

use App\Enums\EnrollmentStatus;
use App\Models\AcademicSession;
use App\Models\ClassTeacherAssignment;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherSubjectAssignment;
use Illuminate\Support\Collection;

/**
 * Who teaches whom in the current session. A teacher teaches a student as class teacher of the section, or as
 * the section's teacher of a subject the student takes.
 */
class TeacherStudentLinks
{
    /**
     * Every section the teacher is assigned to (class teacher or subject teacher).
     *
     * @return list<int>
     */
    public function sectionIds(Teacher $teacher): array
    {
        return $this->ids($this->classTeacherSectionIds($teacher), $this->subjectAssignments($teacher)->pluck('section_id')->all());
    }

    /**
     * @return list<int>
     */
    public function classTeacherSectionIds(Teacher $teacher): array
    {
        $session = AcademicSession::current();

        if ($session === null) {
            return [];
        }

        return $this->ids(ClassTeacherAssignment::query()->where('academic_session_id', $session->id)->where('teacher_id', $teacher->id)->pluck('section_id')->all());
    }

    /**
     * The teachers of one student with the subjects they teach to that student.
     *
     * @return list<array{teacher: Teacher, subjects: list<Subject>, is_class_teacher: bool}>
     */
    public function teachersOf(Student $student): array
    {
        $enrollment = $student->currentEnrollment();

        if ($enrollment === null || $enrollment->status !== EnrollmentStatus::Active) {
            return [];
        }

        $subjectIds = $enrollment->subjects()->pluck('subject_id')->all();
        $classTeacher = ClassTeacherAssignment::query()->with('teacher.user')
            ->where('academic_session_id', $enrollment->academic_session_id)->where('section_id', $enrollment->section_id)->first();
        $assignments = TeacherSubjectAssignment::query()->with(['teacher.user', 'subject'])
            ->where('academic_session_id', $enrollment->academic_session_id)->where('section_id', $enrollment->section_id)
            ->whereIn('subject_id', $subjectIds)->get();

        $links = [];

        if ($classTeacher?->teacher !== null) {
            $links[$classTeacher->teacher_id] = ['teacher' => $classTeacher->teacher, 'subjects' => [], 'is_class_teacher' => true];
        }

        foreach ($assignments as $assignment) {
            $links[$assignment->teacher_id] ??= ['teacher' => $assignment->teacher, 'subjects' => [], 'is_class_teacher' => false];
            $links[$assignment->teacher_id]['subjects'][] = $assignment->subject;
        }

        // A teacher who has left (soft deleted) is no longer a teacher of the student.
        return array_values(array_filter($links, fn (array $link): bool => ! $link['teacher']->trashed()));
    }

    /**
     * The students the teacher teaches, with their guardians.
     *
     * @return Collection<int, Student>
     */
    public function studentsOf(Teacher $teacher): Collection
    {
        $session = AcademicSession::current();

        if ($session === null) {
            return collect();
        }

        $classSections = $this->classTeacherSectionIds($teacher);
        $assignments = $this->subjectAssignments($teacher);
        $sectionIds = $this->ids($classSections, $assignments->pluck('section_id')->all());

        return StudentEnrollment::query()->with(['student.guardians.user', 'subjects'])
            ->where('academic_session_id', $session->id)->whereIn('section_id', $sectionIds)
            ->where('status', EnrollmentStatus::Active->value)
            ->orderBy('section_id')->orderBy('roll_no')->get()
            ->filter(function (StudentEnrollment $enrollment) use ($classSections, $assignments): bool {
                if (in_array($enrollment->section_id, $classSections, true)) {
                    return true;
                }

                $taken = $enrollment->subjects->pluck('subject_id')->all();

                return $assignments->contains(fn (TeacherSubjectAssignment $a): bool => $a->section_id === $enrollment->section_id && in_array($a->subject_id, $taken, true));
            })
            ->map(fn (StudentEnrollment $enrollment): Student => $enrollment->student)
            ->reject(fn (Student $student): bool => $student->trashed())
            ->values();
    }

    /**
     * @return Collection<int, TeacherSubjectAssignment>
     */
    private function subjectAssignments(Teacher $teacher): Collection
    {
        $session = AcademicSession::current();

        if ($session === null) {
            return collect();
        }

        return TeacherSubjectAssignment::query()->where('academic_session_id', $session->id)->where('teacher_id', $teacher->id)->get()->toBase();
    }

    /**
     * @param  array<array-key, mixed>  ...$lists
     * @return list<int>
     */
    private function ids(array ...$lists): array
    {
        return array_values(array_unique(array_map(intval(...), array_merge(...array_map(array_values(...), $lists)))));
    }
}
