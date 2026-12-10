<?php

namespace App\Services\Results;

use App\Enums\ExamStatus;
use App\Enums\MarkStatus;
use App\Enums\ResultOutcome;
use App\Enums\ResultStatus;
use App\Exceptions\DomainException;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\ExamResult;
use App\Models\ExamSubject;
use App\Models\GradeScale;
use App\Models\StudentEnrollment;
use App\Services\Exams\ExamCandidates;
use App\Support\ActivityLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Turns approved marks into results: one row per candidate with a row per paper, then merit positions.
 * Processing is repeatable and deterministic — it replaces the unpublished rows of the processed classes.
 */
class ResultProcessor
{
    public function __construct(
        private readonly ExamCandidates $candidates,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * The candidates of one class with the papers each of them sits (students without a paper are left out).
     *
     * @return Collection<int, array{enrollment: StudentEnrollment, papers: Collection<int, ExamSubject>, subjects: array<int, bool>}>
     */
    public function candidatesOf(Exam $exam, int $classId): Collection
    {
        $papers = ExamSubject::query()->where('exam_id', $exam->id)->where('school_class_id', $classId)->orderBy('id')->get();
        $rows = [];

        foreach ($this->candidates->enrollments($exam, $classId) as $enrollment) {
            $subjects = $this->candidates->subjectMap($enrollment);
            $own = $papers->filter(fn (ExamSubject $p): bool => array_key_exists($p->subject_id, $subjects))->values()->toBase();

            if ($own->isNotEmpty()) {
                $rows[] = ['enrollment' => $enrollment, 'papers' => $own, 'subjects' => $subjects];
            }
        }

        return collect($rows);
    }

    /**
     * @return int number of results written
     */
    public function process(Exam $exam, ?int $classId): int
    {
        $count = DB::transaction(function () use ($exam, $classId): int {
            $exam = $this->lock($exam);
            $this->assertOpen($exam);

            $scale = GradeScale::query()->with('ranges')->where('is_default', true)->where('is_active', true)->first();

            if ($scale === null || $scale->ranges->isEmpty()) {
                throw new DomainException(__('results.no_grade_scale'), 'no_grade_scale', 422);
            }

            $calculator = GradeCalculator::fromScale($scale);
            $classIds = $exam->classes()->pluck('school_classes.id')->map(fn (mixed $id): int => (int) $id);

            if ($classId !== null) {
                if (! $classIds->contains($classId)) {
                    throw new DomainException(__('results.class_not_in_exam'), 'class_not_in_exam', 422);
                }

                $classIds = collect([$classId]);
            }

            $total = 0;
            $missing = 0;
            $batches = [];

            foreach ($classIds as $id) {
                $candidates = $this->candidatesOf($exam, $id);
                $marks = ExamMark::query()->where('exam_id', $exam->id)
                    ->whereIn('student_enrollment_id', $candidates->map(fn (array $row): int => $row['enrollment']->id))
                    ->get()
                    ->keyBy(fn (ExamMark $mark): string => "{$mark->exam_subject_id}:{$mark->student_enrollment_id}");

                foreach ($candidates as $row) {
                    foreach ($row['papers'] as $paper) {
                        $mark = $marks->get("{$paper->id}:{$row['enrollment']->id}");

                        if ($mark === null || $mark->status !== MarkStatus::Approved) {
                            $missing++;
                        }
                    }
                }

                $batches[$id] = [$candidates, $marks];
            }

            if ($missing > 0) {
                throw new DomainException(__('results.marks_not_approved', ['count' => $missing]), 'marks_not_approved', 422);
            }

            ExamResult::query()->where('exam_id', $exam->id)->whereIn('school_class_id', $classIds)->delete();

            foreach ($batches as $id => [$candidates, $marks]) {
                $total += $this->writeClass($exam, $id, $scale, $calculator, $candidates, $marks);
            }

            if ($total === 0) {
                throw new DomainException(__('results.no_candidates'), 'no_candidates', 422);
            }

            return $total;
        });

        $this->logger->log('results', 'processed', $exam, "Processed results of exam #{$exam->id}", ['count' => $count, 'school_class_id' => $classId]);

        return $count;
    }

    /**
     * Lock the exam row so two people cannot process, approve or publish at the same time.
     */
    public function lock(Exam $exam): Exam
    {
        return Exam::query()->lockForUpdate()->findOrFail($exam->id);
    }

    public function assertOpen(Exam $exam): void
    {
        if ($exam->status === ExamStatus::Published) {
            throw new DomainException(__('results.exam_published'), 'exam_published', 409);
        }

        if ($exam->status !== ExamStatus::Scheduled) {
            throw new DomainException(__('results.exam_not_scheduled'), 'exam_not_scheduled', 422);
        }
    }

    /**
     * @param  Collection<int, array{enrollment: StudentEnrollment, papers: Collection<int, ExamSubject>, subjects: array<int, bool>}>  $candidates
     * @param  Collection<string, ExamMark>  $marks
     */
    private function writeClass(Exam $exam, int $classId, GradeScale $scale, GradeCalculator $calculator, Collection $candidates, Collection $marks): int
    {
        $computed = [];

        foreach ($candidates as $row) {
            $enrollment = $row['enrollment'];
            $subjects = [];
            $papers = [];
            $total = 0;

            foreach ($row['papers'] as $paper) {
                /** @var ExamMark $mark */
                $mark = $marks->get("{$paper->id}:{$enrollment->id}");
                $full = GradeCalculator::hundredths($paper->total_marks);
                $graded = $calculator->paper(
                    GradeCalculator::hundredths($mark->total),
                    $full,
                    GradeCalculator::hundredths($paper->pass_marks),
                    $mark->is_absent,
                );
                $fourth = $row['subjects'][$paper->subject_id];
                $total += $graded['total'];

                $papers[] = ['point' => $graded['point'], 'is_pass' => $graded['is_pass'], 'is_absent' => $mark->is_absent, 'is_fourth' => $fourth];
                $subjects[] = [
                    'subject_id' => $paper->subject_id,
                    'is_optional' => $fourth,
                    'is_absent' => $mark->is_absent,
                    'full_marks' => GradeCalculator::decimal($full),
                    'total_marks' => GradeCalculator::decimal($graded['total']),
                    'grade' => $graded['grade'],
                    'grade_point' => GradeCalculator::decimal($graded['point']),
                    'is_pass' => $graded['is_pass'],
                ];
            }

            $computed[$enrollment->id] = [
                'enrollment' => $enrollment,
                'overall' => $calculator->overall($papers),
                'total' => $total,
                'subjects' => $subjects,
            ];
        }

        $passed = array_filter($computed, fn (array $r): bool => $r['overall']['outcome'] === ResultOutcome::Pass);
        $score = fn (array $r): array => ['gpa' => $r['overall']['gpa'], 'total' => $r['total']];

        $classPositions = GradeCalculator::rank(array_map($score, $passed));
        $sectionPositions = $this->rankWithin($passed, fn (array $r): int => $r['enrollment']->section_id, $score);
        $groupPositions = $this->rankWithin($passed, fn (array $r): ?int => $r['enrollment']->academic_group_id, $score);

        foreach ($computed as $id => $r) {
            $enrollment = $r['enrollment'];
            $result = ExamResult::query()->create([
                'exam_id' => $exam->id,
                'student_enrollment_id' => $id,
                'student_id' => $enrollment->student_id,
                'school_class_id' => $classId,
                'section_id' => $enrollment->section_id,
                'academic_group_id' => $enrollment->academic_group_id,
                'grade_scale_id' => $scale->id,
                'total_marks' => GradeCalculator::decimal($r['total']),
                'gpa' => GradeCalculator::decimal($r['overall']['gpa']),
                'grade' => $r['overall']['grade'],
                'result_status' => $r['overall']['outcome'],
                'failed_subject_count' => $r['overall']['failed'],
                'class_position' => $classPositions[$id] ?? null,
                'section_position' => $sectionPositions[$id] ?? null,
                'group_position' => $groupPositions[$id] ?? null,
                'status' => ResultStatus::Draft,
            ]);

            $result->subjects()->createMany($r['subjects']);
        }

        return count($computed);
    }

    /**
     * Positions inside each section or group; students without one (null key) get no position.
     *
     * @param  array<int, array<string, mixed>>  $passed  keyed by enrollment id
     * @param  callable(array<string, mixed>): ?int  $key
     * @param  callable(array<string, mixed>): array{gpa: int, total: int}  $score
     * @return array<int, int>
     */
    private function rankWithin(array $passed, callable $key, callable $score): array
    {
        $buckets = [];

        foreach ($passed as $id => $row) {
            $bucket = $key($row);

            if ($bucket !== null) {
                $buckets[$bucket][$id] = $score($row);
            }
        }

        $positions = [];

        foreach ($buckets as $bucket) {
            $positions += GradeCalculator::rank($bucket);
        }

        return $positions;
    }
}
