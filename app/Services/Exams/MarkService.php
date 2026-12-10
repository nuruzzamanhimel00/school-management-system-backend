<?php

namespace App\Services\Exams;

use App\Enums\ExamStatus;
use App\Enums\MarkStatus;
use App\Enums\ResultStatus;
use App\Exceptions\DomainException;
use App\Models\AcademicSession;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\ExamResult;
use App\Models\ExamSubject;
use App\Models\Section;
use App\Models\StudentEnrollment;
use App\Models\Teacher;
use App\Models\TeacherSubjectAssignment;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Marks entry and its verification chain (draft → submitted → verified → approved).
 *
 * A `$teacher` argument means "the signed-in teacher": only the sections and subjects assigned to them in the
 * current session exist for them. Without it the caller is an admin whose permissions the routes have checked.
 */
class MarkService
{
    public function __construct(
        private readonly ExamCandidates $candidates,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @return list<array{id: int, name: string, name_bn: string|null, status: string}>
     */
    public function exams(?Teacher $teacher = null): array
    {
        $query = Exam::query()->whereIn('status', [ExamStatus::Scheduled, ExamStatus::Published])
            ->orderByDesc('start_date')->orderByDesc('id');

        if ($teacher !== null) {
            $sessionId = AcademicSession::current()?->id;
            $assigned = $this->assignments($teacher);

            if ($sessionId === null || $assigned->isEmpty()) {
                return [];
            }

            $query->where('academic_session_id', $sessionId)->whereHas('subjects', function (Builder $q) use ($assigned): void {
                $q->where(function (Builder $any) use ($assigned): void {
                    foreach ($assigned as $assignment) {
                        $any->orWhere(fn (Builder $one) => $one->where('subject_id', $assignment->subject_id)->where('school_class_id', $assignment->section->school_class_id));
                    }
                });
            });
        }

        return array_values($query->get()->map(fn (Exam $exam): array => [
            'id' => $exam->id,
            'name' => $exam->name,
            'name_bn' => $exam->name_bn,
            'status' => $exam->status->value,
        ])->all());
    }

    /**
     * One row per paper and section that has candidates.
     *
     * @return list<array{exam_subject: ExamSubject, section: Section, candidates: int, entered: int, status: string}>
     */
    public function papers(int $examId, ?Teacher $teacher = null): array
    {
        $exam = Exam::query()->findOrFail($examId);

        if ($exam->status === ExamStatus::Draft && $teacher !== null) {
            return [];
        }

        $allowed = null;

        if ($teacher !== null) {
            if (AcademicSession::current()?->id !== $exam->academic_session_id) {
                return [];
            }

            $allowed = $this->assignments($teacher)->mapWithKeys(fn (TeacherSubjectAssignment $a): array => ["{$a->section_id}:{$a->subject_id}" => true]);
        }

        $papers = ExamSubject::query()->with(['schoolClass', 'subject', 'classroom'])->where('exam_id', $exam->id)
            ->orderBy('school_class_id')->orderByRaw('exam_date is null')->orderBy('exam_date')->orderBy('start_time')->orderBy('id')
            ->get();

        $sections = Section::query()->with(['schoolClass', 'shift'])->whereIn('school_class_id', $papers->pluck('school_class_id')->unique())
            ->orderBy('name')->orderBy('id')->get()->groupBy('school_class_id');

        $marks = ExamMark::query()->where('exam_id', $exam->id)->get()->groupBy('exam_subject_id');
        $enrolled = [];
        $rows = [];

        foreach ($papers as $paper) {
            $classId = $paper->school_class_id;
            $enrolled[$classId] ??= $this->candidates->enrollments($exam, $classId)->groupBy('section_id');
            $paperMarks = ($marks->get($paper->id) ?? new Collection)->keyBy('student_enrollment_id');

            foreach ($sections->get($classId) ?? [] as $section) {
                if ($allowed !== null && ! $allowed->has("{$section->id}:{$paper->subject_id}")) {
                    continue;
                }

                $takers = ($enrolled[$classId]->get($section->id) ?? new Collection)
                    ->filter(fn (StudentEnrollment $e): bool => array_key_exists($paper->subject_id, $this->candidates->subjectMap($e)));

                if ($takers->isEmpty()) {
                    continue;
                }

                $entered = $takers->map(fn (StudentEnrollment $e) => $paperMarks->get($e->id))->filter();

                $rows[] = [
                    'exam_subject' => $paper,
                    'section' => $section,
                    'candidates' => $takers->count(),
                    'entered' => $entered->count(),
                    'status' => $this->overallStatus($entered, $takers->count()),
                ];
            }
        }

        return $rows;
    }

    /**
     * @return array{exam: Exam, exam_subject: ExamSubject, section: Section, status: string, can_edit: bool, students: list<array<string, mixed>>}
     */
    public function grid(int $examSubjectId, int $sectionId, User $actor, ?Teacher $teacher = null): array
    {
        [$paper, $section] = $this->paper($examSubjectId, $sectionId, $teacher);

        if ($teacher !== null && $paper->exam->status === ExamStatus::Draft) {
            throw new DomainException(__('exams.not_scheduled'), 'exam_not_scheduled');
        }

        $takers = $this->candidates->forSubject($paper, $section->id);
        $marks = ExamMark::query()->where('exam_subject_id', $paper->id)->whereIn('student_enrollment_id', $takers->modelKeys())
            ->get()->keyBy('student_enrollment_id');
        $editable = $this->editableStatuses($actor, $teacher);

        $students = array_values($takers->map(function (StudentEnrollment $enrollment) use ($marks): array {
            $mark = $marks->get($enrollment->id);
            $row = [
                'student_enrollment_id' => $enrollment->id,
                'student_id' => $enrollment->student_id,
                'name' => $enrollment->student->name,
                'name_bn' => $enrollment->student->name_bn,
                'student_uid' => $enrollment->student->student_uid,
                'roll_no' => $enrollment->roll_no,
            ];

            foreach (ExamSubjectService::COMPONENTS as $component) {
                $row[$component] = $mark?->getAttribute($component);
            }

            return $row + ['total' => $mark?->total, 'is_absent' => (bool) $mark?->is_absent, 'status' => $mark?->status->value];
        })->all());

        $open = $paper->exam->status === ExamStatus::Scheduled && $editable !== []
            && $takers->contains(fn (StudentEnrollment $e): bool => ! $marks->has($e->id) || in_array($marks->get($e->id)->status, $editable, true));

        return [
            'exam' => $paper->exam,
            'exam_subject' => $paper,
            'section' => $section,
            'status' => $this->overallStatus($marks->values(), $takers->count()),
            'can_edit' => $open,
            'students' => $students,
        ];
    }

    /**
     * Save (and optionally submit) the marks of one paper and section.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    public function save(int $examSubjectId, int $sectionId, array $rows, bool $submit, User $actor, ?Teacher $teacher = null): void
    {
        [$paper, $section] = $this->paper($examSubjectId, $sectionId, $teacher);
        $this->assertOpenForMarks($paper->exam);
        $editable = $this->editableStatuses($actor, $teacher);

        DB::transaction(function () use ($paper, $section, $rows, $submit, $actor, $editable): void {
            Exam::query()->whereKey($paper->exam_id)->lockForUpdate()->first();

            $takers = $this->candidates->forSubject($paper, $section->id)->keyBy('id');
            $marks = ExamMark::query()->where('exam_subject_id', $paper->id)->whereIn('student_enrollment_id', $takers->keys())
                ->lockForUpdate()->get()->keyBy('student_enrollment_id');

            foreach ($rows as $index => $row) {
                $enrollment = $takers->get((int) $row['student_enrollment_id'])
                    ?? throw ValidationException::withMessages(["marks.$index.student_enrollment_id" => __('exams.not_a_candidate')]);
                $mark = $marks->get($enrollment->id);

                if ($mark !== null && ! in_array($mark->status, $editable, true)) {
                    throw new DomainException(__('exams.marks_locked'), 'marks_locked');
                }

                $values = $this->values($paper, $row, $index);

                if ($values === null) {
                    // Nothing entered: a draft row disappears, anything further along has to stay complete.
                    if ($mark !== null && $mark->status !== MarkStatus::Draft) {
                        throw $this->incomplete();
                    }

                    $mark?->delete();
                    $marks->forget($enrollment->id);

                    continue;
                }

                $mark ??= new ExamMark([
                    'exam_id' => $paper->exam_id,
                    'exam_subject_id' => $paper->id,
                    'student_enrollment_id' => $enrollment->id,
                    'student_id' => $enrollment->student_id,
                    'status' => MarkStatus::Draft,
                ]);
                $mark->fill($values + ['entered_by' => $actor->id]);

                if ($mark->status === MarkStatus::Submitted && ! $this->isComplete($paper, $mark)) {
                    throw $this->incomplete();
                }

                $mark->save();
                $marks->put($enrollment->id, $mark);
            }

            if (! $submit) {
                return;
            }

            foreach ($takers->keys() as $enrollmentId) {
                $mark = $marks->get($enrollmentId);

                if ($mark === null || ! $this->isComplete($paper, $mark)) {
                    throw $this->incomplete();
                }
            }

            foreach ($marks as $mark) {
                if ($mark->status === MarkStatus::Draft) {
                    $mark->forceFill(['status' => MarkStatus::Submitted])->save();
                }
            }
        });

        $this->logger->log('exams', $submit ? 'marks_submitted' : 'marks_saved', $paper, ($submit ? 'Submitted' : 'Saved')." marks of paper #{$paper->id}", ['section_id' => $section->id]);
    }

    public function verify(int $examSubjectId, int $sectionId, User $actor): void
    {
        $this->move($examSubjectId, $sectionId, [MarkStatus::Submitted], [
            'status' => MarkStatus::Verified, 'verified_by' => $actor->id, 'verified_at' => now(),
        ], 'marks_verified');
    }

    public function approve(int $examSubjectId, int $sectionId, User $actor): void
    {
        $this->move($examSubjectId, $sectionId, [MarkStatus::Verified], [
            'status' => MarkStatus::Approved, 'approved_by' => $actor->id, 'approved_at' => now(),
        ], 'marks_approved');
    }

    public function reopen(int $examSubjectId, int $sectionId): void
    {
        $this->move($examSubjectId, $sectionId, [MarkStatus::Submitted, MarkStatus::Verified, MarkStatus::Approved], [
            'status' => MarkStatus::Draft, 'verified_by' => null, 'verified_at' => null, 'approved_by' => null, 'approved_at' => null,
        ], 'marks_reopened');
    }

    /**
     * @param  list<MarkStatus>  $from
     * @param  array<string, mixed>  $changes
     */
    private function move(int $examSubjectId, int $sectionId, array $from, array $changes, string $action): void
    {
        [$paper, $section] = $this->paper($examSubjectId, $sectionId, null);

        if ($paper->exam->status === ExamStatus::Published) {
            throw new DomainException(__('exams.published'), 'exam_published');
        }

        $count = DB::transaction(function () use ($paper, $section, $from, $changes, $action): int {
            Exam::query()->whereKey($paper->exam_id)->lockForUpdate()->first();

            $count = ExamMark::query()->where('exam_subject_id', $paper->id)->whereIn('status', $from)
                ->whereHas('enrollment', fn (Builder $q) => $q->where('section_id', $section->id))
                ->update($changes);

            // Results computed from the old marks must not survive them.
            if ($count > 0 && $action === 'marks_reopened') {
                ExamResult::query()->where('exam_id', $paper->exam_id)->where('school_class_id', $paper->school_class_id)
                    ->where('status', '!=', ResultStatus::Published)->delete();
            }

            return $count;
        });

        if ($count === 0) {
            throw new DomainException(__('exams.marks_wrong_status'), 'marks_wrong_status');
        }

        $this->logger->log('exams', $action, $paper, ucfirst(str_replace('_', ' ', $action))." for paper #{$paper->id}", ['section_id' => $section->id, 'count' => $count]);
    }

    /**
     * @return array{0: ExamSubject, 1: Section}
     */
    private function paper(int $examSubjectId, int $sectionId, ?Teacher $teacher): array
    {
        $paper = ExamSubject::query()->with(['exam', 'schoolClass', 'subject', 'classroom'])->whereHas('exam')->findOrFail($examSubjectId);
        $section = Section::query()->with(['schoolClass', 'shift'])->where('school_class_id', $paper->school_class_id)->findOrFail($sectionId);

        if ($teacher !== null) {
            $assigned = AcademicSession::current()?->id === $paper->exam->academic_session_id
                && $this->assignments($teacher)->contains(fn (TeacherSubjectAssignment $a): bool => $a->section_id === $section->id && $a->subject_id === $paper->subject_id);

            if (! $assigned) {
                throw new DomainException(__('exams.not_your_subject'), 'not_your_subject', 403);
            }
        }

        return [$paper, $section];
    }

    /**
     * @return Collection<int, TeacherSubjectAssignment> the teacher's assignments of the current session
     */
    private function assignments(Teacher $teacher): Collection
    {
        return TeacherSubjectAssignment::query()->with('section')
            ->where('teacher_id', $teacher->id)
            ->where('academic_session_id', AcademicSession::current()?->id)
            ->get();
    }

    private function assertOpenForMarks(Exam $exam): void
    {
        if ($exam->status === ExamStatus::Published) {
            throw new DomainException(__('exams.published'), 'exam_published');
        }

        if ($exam->status !== ExamStatus::Scheduled) {
            throw new DomainException(__('exams.not_scheduled'), 'exam_not_scheduled');
        }
    }

    /**
     * @return list<MarkStatus>
     */
    private function editableStatuses(User $actor, ?Teacher $teacher): array
    {
        if ($teacher !== null) {
            return [MarkStatus::Draft];
        }

        return $actor->can('exams.marks.update') ? [MarkStatus::Draft, MarkStatus::Submitted] : [];
    }

    /**
     * The stored form of one grid row, or null when nothing was entered.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>|null
     */
    private function values(ExamSubject $paper, array $row, int $index): ?array
    {
        $absent = (bool) ($row['is_absent'] ?? false);
        $values = ['is_absent' => $absent];
        $errors = [];
        $total = 0;
        $entered = false;

        foreach (ExamSubjectService::COMPONENTS as $component) {
            $value = $absent ? null : ($row[$component] ?? null);
            $values[$component] = null;

            if ($value === null || $value === '') {
                continue;
            }

            $cents = (int) round((float) $value * 100);
            $max = (int) round((float) $paper->getAttribute($component.'_max') * 100);

            if ($max === 0) {
                $errors["marks.$index.$component"] = __('exams.component_unused');
            } elseif ($cents > $max) {
                $errors["marks.$index.$component"] = __('exams.component_too_high', ['max' => number_format($max / 100, 2, '.', '')]);
            }

            $values[$component] = $cents / 100;
            $total += $cents;
            $entered = true;
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $absent || $entered ? $values + ['total' => $total / 100] : null;
    }

    /**
     * Absent, or every component the paper uses has a mark.
     */
    private function isComplete(ExamSubject $paper, ExamMark $mark): bool
    {
        if ($mark->is_absent) {
            return true;
        }

        foreach (ExamSubjectService::COMPONENTS as $component) {
            if ((float) $paper->getAttribute($component.'_max') > 0 && $mark->getAttribute($component) === null) {
                return false;
            }
        }

        return true;
    }

    private function incomplete(): DomainException
    {
        return new DomainException(__('exams.marks_incomplete'), 'marks_incomplete', 422);
    }

    /**
     * @param  BaseCollection<int, ExamMark>  $marks  the marks entered for the candidates
     */
    private function overallStatus(BaseCollection $marks, int $candidates): string
    {
        if ($marks->isEmpty()) {
            return 'none';
        }

        $statuses = $marks->map(fn (ExamMark $mark): string => $mark->status->value)->unique();

        // Some candidates still missing: only "draft" describes that truthfully.
        if ($statuses->count() > 1 || ($marks->count() < $candidates && $statuses->first() !== MarkStatus::Draft->value)) {
            return 'mixed';
        }

        return (string) $statuses->first();
    }
}
