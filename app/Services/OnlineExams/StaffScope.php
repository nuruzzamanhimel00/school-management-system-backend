<?php

namespace App\Services\OnlineExams;

use App\Models\AcademicSession;
use App\Models\ClassSubject;
use App\Models\Section;
use App\Models\Teacher;
use App\Models\TeacherSubjectAssignment;
use App\Services\Learning\TeachingScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * What a teacher may see and write in online exams and live classes: the class + subject pairs (with sections)
 * of their subject assignments in the current session. Admins (`$teacher === null`) are not limited.
 */
class StaffScope
{
    public function __construct(private readonly TeachingScope $teaching) {}

    /**
     * @return Collection<int, array{class_id: int, subject_id: int, section_ids: non-empty-list<int>}>
     */
    public function pairs(Teacher $teacher): Collection
    {
        $session = AcademicSession::current();
        $pairs = [];

        if ($session !== null) {
            $rows = TeacherSubjectAssignment::query()->with('section')
                ->where('academic_session_id', $session->id)->where('teacher_id', $teacher->id)->get();

            foreach ($rows as $row) {
                $classId = (int) $row->section->school_class_id;
                $subjectId = (int) $row->subject_id;
                $key = "$classId:$subjectId";
                $pairs[$key] ??= ['class_id' => $classId, 'subject_id' => $subjectId, 'section_ids' => []];
                $pairs[$key]['section_ids'][] = (int) $row->section_id;
            }
        }

        return collect(array_values($pairs));
    }

    /**
     * Limit a query with `school_class_id` and `subject_id` columns to the teacher's pairs.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     */
    public function limit(Builder $query, Teacher $teacher): void
    {
        $pairs = $this->pairs($teacher);

        $query->where(function (Builder $q) use ($pairs): void {
            if ($pairs->isEmpty()) {
                $q->whereRaw('1 = 0');
            }

            foreach ($pairs as $pair) {
                $q->orWhere(fn (Builder $one) => $one->where('school_class_id', $pair['class_id'])->where('subject_id', $pair['subject_id']));
            }
        });
    }

    /**
     * The subject must belong to the class and, for a teacher, be one they teach there.
     *
     * @return list<int> the teacher's sections for the pair (empty for admins)
     */
    public function assertPair(?Teacher $teacher, int $classId, int $subjectId): array
    {
        if ($teacher !== null) {
            return $this->teaching->assertTeaches($teacher, $classId, $subjectId);
        }

        if (! ClassSubject::query()->where('school_class_id', $classId)->where('subject_id', $subjectId)->exists()) {
            throw ValidationException::withMessages(['subject_id' => __('online_exams.subject_not_in_class')]);
        }

        return [];
    }

    /**
     * Whether the sections cover every active section of the class.
     *
     * @param  list<int>  $sectionIds
     */
    public function coversClass(array $sectionIds, int $classId): bool
    {
        return ! Section::query()->where('school_class_id', $classId)->where('is_active', true)->whereNotIn('id', $sectionIds)->exists();
    }
}
