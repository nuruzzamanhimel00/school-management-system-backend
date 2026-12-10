<?php

namespace App\Services\Learning;

use App\Exceptions\DomainException;
use App\Models\AcademicSession;
use App\Models\Teacher;
use App\Models\TeacherSubjectAssignment;
use Illuminate\Database\Eloquent\Builder;

/**
 * What a teacher may write about: a class + subject (+ section) they hold a subject assignment for in the current session.
 */
class TeachingScope
{
    public function currentSession(): AcademicSession
    {
        return AcademicSession::current() ?? throw new DomainException(__('messages.no_current_session'), 'no_current_session', 422);
    }

    /**
     * @return list<int> the teacher's sections of this class for this subject
     */
    public function sectionIds(Teacher $teacher, int $classId, int $subjectId): array
    {
        $session = AcademicSession::current();

        if ($session === null) {
            return [];
        }

        return array_values(TeacherSubjectAssignment::query()
            ->where('academic_session_id', $session->id)->where('teacher_id', $teacher->id)->where('subject_id', $subjectId)
            ->whereHas('section', fn (Builder $q) => $q->where('school_class_id', $classId))
            ->pluck('section_id')->map(fn (mixed $id): int => (int) $id)->all());
    }

    public function teaches(Teacher $teacher, int $classId, int $subjectId): bool
    {
        return $this->sectionIds($teacher, $classId, $subjectId) !== [];
    }

    /**
     * @return list<int> the teacher's sections; throws when there are none
     */
    public function assertTeaches(Teacher $teacher, int $classId, int $subjectId): array
    {
        $ids = $this->sectionIds($teacher, $classId, $subjectId);

        return $ids !== [] ? $ids : throw $this->notYours();
    }

    public function notYours(): DomainException
    {
        return new DomainException(__('learning.not_your_subject'), 'not_your_subject', 403);
    }
}
