<?php

namespace App\Services\Results;

use App\Enums\ExamStatus;
use App\Enums\MarkStatus;
use App\Enums\ResultOutcome;
use App\Enums\ResultStatus;
use App\Exceptions\DomainException;
use App\Models\ClassTeacherAssignment;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\ExamResult;
use App\Models\ExamSubject;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherSubjectAssignment;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Facades\DB;

/**
 * Reading results and moving them through draft → approved → published (and back).
 */
class ResultService
{
    /** Relations a ResultBrief needs. */
    public const BRIEF = ['exam', 'student', 'enrollment', 'schoolClass', 'section', 'group'];

    public function __construct(
        private readonly ResultProcessor $processor,
        private readonly ResultNotifier $notifier,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @return Collection<int, Exam>
     */
    public function exams(): Collection
    {
        return Exam::query()->with(['classes', 'academicSession'])
            ->whereIn('status', [ExamStatus::Scheduled, ExamStatus::Published])
            ->latest('start_date')->latest('id')->get();
    }

    /**
     * Where each class of the exam stands.
     *
     * @return list<array<string, mixed>>
     */
    public function summary(Exam $exam): array
    {
        $results = ExamResult::query()->where('exam_id', $exam->id)->get()->groupBy('school_class_id');
        $statuses = ExamMark::query()->where('exam_id', $exam->id)->get(['exam_subject_id', 'student_enrollment_id', 'status'])
            ->keyBy(fn (ExamMark $mark): string => "{$mark->exam_subject_id}:{$mark->student_enrollment_id}");
        $rows = [];

        foreach ($exam->classes()->orderBy('sort_order')->orderBy('school_classes.id')->get() as $class) {
            /** @var SchoolClass $class */
            $candidates = $this->processor->candidatesOf($exam, $class->id);
            $own = $results->get($class->id) ?? new Collection;

            $rows[] = [
                'class' => ['id' => $class->id, 'name' => $class->name, 'name_bn' => $class->name_bn],
                'candidates' => $candidates->count(),
                'processed' => $own->count(),
                'passed' => $own->where('result_status', ResultOutcome::Pass)->count(),
                'failed' => $own->where('result_status', ResultOutcome::Fail)->count(),
                'absent' => $own->where('result_status', ResultOutcome::Absent)->count(),
                'status' => match (true) {
                    $own->isEmpty() => 'none',
                    $own->contains('status', ResultStatus::Draft) => 'draft',
                    $own->contains('status', ResultStatus::Approved) => 'approved',
                    default => 'published',
                },
                'pending' => $this->pending($candidates, $statuses),
            ];
        }

        return $rows;
    }

    /**
     * Papers and sections whose marks are not all approved yet.
     *
     * @param  BaseCollection<int, array{enrollment: StudentEnrollment, papers: BaseCollection<int, ExamSubject>, subjects: array<int, bool>}>  $candidates
     * @param  Collection<string, ExamMark>  $marks
     * @return list<array{subject: array<string, mixed>, section: array<string, mixed>, status: string}>
     */
    private function pending(BaseCollection $candidates, Collection $marks): array
    {
        $found = [];

        foreach ($candidates as $row) {
            foreach ($row['papers'] as $paper) {
                $enrollment = $row['enrollment'];
                $key = "{$paper->subject_id}:{$enrollment->section_id}";
                $found[$key] ??= ['subject_id' => $paper->subject_id, 'section' => $enrollment->section, 'statuses' => []];
                $mark = $marks->get("{$paper->id}:{$enrollment->id}");
                $found[$key]['statuses'][$mark === null ? 'none' : $mark->status->value] = true;
            }
        }

        $subjects = Subject::query()->whereIn('id', array_column($found, 'subject_id'))->get()->keyBy('id');
        $pending = [];

        foreach ($found as $entry) {
            $statuses = array_keys($entry['statuses']);

            if ($statuses === [MarkStatus::Approved->value]) {
                continue;
            }

            /** @var Subject $subject */
            $subject = $subjects->get($entry['subject_id']);
            /** @var Section $section */
            $section = $entry['section'];

            $pending[] = [
                'subject' => ['id' => $subject->id, 'name' => $subject->name, 'name_bn' => $subject->name_bn],
                'section' => ['id' => $section->id, 'name' => $section->name],
                'status' => count($statuses) === 1 ? $statuses[0] : 'mixed',
            ];
        }

        return $pending;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, ExamResult>
     */
    public function paginate(Exam $exam, array $filters, ?string $search, int $perPage): LengthAwarePaginator
    {
        $query = ExamResult::query()->with(self::BRIEF)->where('exam_id', $exam->id);

        foreach (['school_class_id', 'section_id', 'result_status'] as $column) {
            if (! empty($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }

        if ($search !== null && $search !== '') {
            $query->whereHas('student', fn (Builder $q) => $q->where(fn (Builder $inner) => $inner
                ->where('name', 'like', "%$search%")->orWhere('name_bn', 'like', "%$search%")->orWhere('student_uid', 'like', "%$search%")));
        }

        return $this->inRollOrder($query)->paginate($perPage);
    }

    /**
     * Passed students in merit order: of a section, a group, or the whole class.
     *
     * @return Collection<int, ExamResult>
     */
    public function meritList(Exam $exam, int $classId, ?int $sectionId, ?int $groupId): Collection
    {
        $column = $sectionId !== null ? 'section_position' : ($groupId !== null ? 'group_position' : 'class_position');

        return ExamResult::query()->with(self::BRIEF)
            ->where('exam_id', $exam->id)->where('school_class_id', $classId)
            ->when($sectionId !== null, fn (Builder $q) => $q->where('section_id', $sectionId))
            ->when($groupId !== null, fn (Builder $q) => $q->where('academic_group_id', $groupId))
            ->whereNotNull($column)
            ->orderBy($column)->orderBy('id')
            ->get();
    }

    /**
     * One student's results, newest exam first. Panels only ever see published ones.
     *
     * @return Collection<int, ExamResult>
     */
    public function history(Student $student, bool $publishedOnly): Collection
    {
        return ExamResult::query()->with(self::BRIEF)
            ->where('student_id', $student->id)
            ->whereHas('exam')
            ->when($publishedOnly, fn (Builder $q) => $q->where('status', ResultStatus::Published))
            ->orderByDesc(Exam::query()->select('start_date')->whereColumn('exams.id', 'exam_results.exam_id')->limit(1))
            ->orderByDesc('id')
            ->get();
    }

    /**
     * A published result of this student; anything else is reported as not found.
     */
    public function publishedOf(Student $student, int $resultId): ExamResult
    {
        return ExamResult::query()->with(self::BRIEF)
            ->where('student_id', $student->id)->where('status', ResultStatus::Published)->whereHas('exam')
            ->findOrFail($resultId);
    }

    public function find(int $resultId): ExamResult
    {
        return ExamResult::query()->with(self::BRIEF)->whereHas('exam')->findOrFail($resultId);
    }

    public function approve(Exam $exam, User $actor): int
    {
        $count = DB::transaction(function () use ($exam, $actor): int {
            $exam = $this->processor->lock($exam);
            $this->processor->assertOpen($exam);

            if (! ExamResult::query()->where('exam_id', $exam->id)->exists()) {
                throw new DomainException(__('results.results_not_processed'), 'results_not_processed', 422);
            }

            $this->assertCurrent($exam);

            return ExamResult::query()->where('exam_id', $exam->id)->where('status', ResultStatus::Draft)
                ->update(['status' => ResultStatus::Approved, 'approved_by' => $actor->id, 'approved_at' => now()]);
        });

        $this->logger->log('results', 'approved', $exam, "Approved results of exam #{$exam->id}", ['count' => $count]);

        return $count;
    }

    public function publish(Exam $exam): int
    {
        $count = DB::transaction(function () use ($exam): int {
            $exam = $this->processor->lock($exam);
            $this->processor->assertOpen($exam);

            $approved = ExamResult::query()->where('exam_id', $exam->id)->where('status', ResultStatus::Approved)
                ->pluck('student_enrollment_id')->flip();

            if ($approved->isEmpty()) {
                throw new DomainException(__('results.results_not_approved'), 'results_not_approved', 422);
            }

            foreach ($exam->classes()->pluck('school_classes.id') as $classId) {
                foreach ($this->processor->candidatesOf($exam, (int) $classId) as $row) {
                    if (! $approved->has($row['enrollment']->id)) {
                        throw new DomainException(__('results.results_not_approved'), 'results_not_approved', 422);
                    }
                }
            }

            $this->assertCurrent($exam);

            $ids = ExamResult::query()->where('exam_id', $exam->id)->where('status', ResultStatus::Approved)->pluck('id');
            ExamResult::query()->whereIn('id', $ids)->update(['status' => ResultStatus::Published, 'published_at' => now()]);
            $exam->forceFill(['status' => ExamStatus::Published])->save();

            $this->notifier->published($exam, $ids->all());

            return $ids->count();
        });

        $this->logger->log('results', 'published', $exam, "Published results of exam #{$exam->id}", ['count' => $count]);

        return $count;
    }

    public function reopen(Exam $exam, string $reason): int
    {
        $count = DB::transaction(function () use ($exam): int {
            $exam = $this->processor->lock($exam);

            $count = ExamResult::query()->where('exam_id', $exam->id)
                ->whereIn('status', [ResultStatus::Approved, ResultStatus::Published])
                ->update(['status' => ResultStatus::Draft, 'approved_by' => null, 'approved_at' => null, 'published_at' => null]);

            if ($count === 0) {
                throw new DomainException(__('results.nothing_to_reopen'), 'results_not_processed', 422);
            }

            if ($exam->status === ExamStatus::Published) {
                $exam->forceFill(['status' => ExamStatus::Scheduled])->save();
            }

            return $count;
        });

        $this->logger->log('results', 'reopened', $exam, "Reopened results of exam #{$exam->id}", ['count' => $count, 'reason' => $reason]);

        return $count;
    }

    /**
     * Published exams that hold results of a section this teacher is assigned to.
     *
     * @return Collection<int, Exam>
     */
    public function teacherExams(Teacher $teacher): Collection
    {
        return Exam::query()->with(['classes', 'academicSession'])
            ->where('status', ExamStatus::Published)
            ->latest('start_date')->latest('id')->get()
            ->filter(fn (Exam $exam): bool => ExamResult::query()->where('exam_id', $exam->id)
                ->where('status', ResultStatus::Published)
                ->whereIn('section_id', $this->teacherSectionIds($teacher, $exam->academic_session_id))
                ->exists())
            ->values();
    }

    /**
     * @return Collection<int, ExamResult>
     */
    public function teacherResults(Teacher $teacher, int $examId, ?int $sectionId): Collection
    {
        $exam = Exam::query()->where('status', ExamStatus::Published)->findOrFail($examId);
        $sections = $this->teacherSectionIds($teacher, $exam->academic_session_id);

        if ($sectionId !== null) {
            if (! in_array($sectionId, $sections, true)) {
                throw new DomainException(__('results.section_not_found'), 'section_not_found', 404);
            }

            $sections = [$sectionId];
        }

        $query = ExamResult::query()->with(self::BRIEF)
            ->where('exam_id', $exam->id)->where('status', ResultStatus::Published)->whereIn('section_id', $sections);

        return $this->inRollOrder($query)->get();
    }

    /**
     * @return list<int>
     */
    private function teacherSectionIds(Teacher $teacher, int $sessionId): array
    {
        return array_values(TeacherSubjectAssignment::query()->where('teacher_id', $teacher->id)->where('academic_session_id', $sessionId)->pluck('section_id')
            ->merge(ClassTeacherAssignment::query()->where('teacher_id', $teacher->id)->where('academic_session_id', $sessionId)->pluck('section_id'))
            ->map(fn (mixed $id): int => (int) $id)->unique()->all());
    }

    /**
     * @param  Builder<ExamResult>  $query
     * @return Builder<ExamResult>
     */
    private function inRollOrder(Builder $query): Builder
    {
        return $query->orderBy('school_class_id')->orderBy('section_id')
            ->orderBy(StudentEnrollment::query()->select('roll_no')->whereColumn('student_enrollments.id', 'exam_results.student_enrollment_id'))
            ->orderBy('id');
    }

    /**
     * Results must still describe the marks: nothing reopened or edited since they were processed.
     */
    private function assertCurrent(Exam $exam): void
    {
        $changed = ExamMark::query()
            ->join('exam_results', function ($join): void {
                $join->on('exam_results.exam_id', '=', 'exam_marks.exam_id')
                    ->on('exam_results.student_enrollment_id', '=', 'exam_marks.student_enrollment_id');
            })
            ->where('exam_marks.exam_id', $exam->id)
            ->where(fn (Builder $q) => $q->where('exam_marks.status', '!=', MarkStatus::Approved->value)
                ->orWhereColumn('exam_marks.updated_at', '>', 'exam_results.created_at'))
            ->exists();

        if ($changed) {
            throw new DomainException(__('results.results_outdated'), 'results_outdated', 409);
        }
    }
}
