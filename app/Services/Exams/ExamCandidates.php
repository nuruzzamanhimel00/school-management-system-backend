<?php

namespace App\Services\Exams;

use App\Enums\EnrollmentStatus;
use App\Models\Exam;
use App\Models\ExamSubject;
use App\Models\StudentEnrollment;
use App\Services\Students\EnrollmentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Who sits an exam and which subjects each of them takes — shared by marks entry and result processing so
 * both always agree. A student takes the subjects recorded on the enrollment; an enrollment without any
 * recorded subjects falls back to the compulsory subjects of its class and group.
 */
class ExamCandidates
{
    public function __construct(private readonly EnrollmentService $enrollments) {}

    /**
     * Active enrollments of the exam's session in one class (optionally one section), in roll order.
     *
     * @return Collection<int, StudentEnrollment>
     */
    public function enrollments(Exam $exam, int $classId, ?int $sectionId = null): Collection
    {
        return StudentEnrollment::query()
            ->with(['student', 'section', 'subjects'])
            ->where('academic_session_id', $exam->academic_session_id)
            ->where('school_class_id', $classId)
            ->where('status', EnrollmentStatus::Active)
            ->when($sectionId !== null, fn (Builder $q) => $q->where('section_id', $sectionId))
            ->whereHas('student', fn (Builder $q) => $q->whereNull('deleted_at'))
            ->orderBy('section_id')->orderBy('roll_no')->orderBy('id')
            ->get();
    }

    /**
     * @return array<int, bool> subject_id => true when it is the student's fourth (optional) subject
     */
    public function subjectMap(StudentEnrollment $enrollment): array
    {
        if ($enrollment->subjects->isNotEmpty()) {
            $map = [];

            foreach ($enrollment->subjects as $subject) {
                $map[$subject->subject_id] = $subject->is_fourth_subject;
            }

            return $map;
        }

        $compulsory = $this->enrollments->offered($enrollment->school_class_id, $enrollment->academic_group_id)
            ->where('is_optional', false)->pluck('subject_id');

        return $compulsory->mapWithKeys(fn (mixed $id): array => [(int) $id => false])->all();
    }

    /**
     * The candidates of one exam subject in one section.
     *
     * @return Collection<int, StudentEnrollment>
     */
    public function forSubject(ExamSubject $examSubject, int $sectionId): Collection
    {
        return $this->enrollments($examSubject->exam, $examSubject->school_class_id, $sectionId)
            ->filter(fn (StudentEnrollment $e): bool => array_key_exists($examSubject->subject_id, $this->subjectMap($e)))
            ->values();
    }
}
