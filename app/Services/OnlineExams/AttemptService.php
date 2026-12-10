<?php

namespace App\Services\OnlineExams;

use App\Enums\AttemptStatus;
use App\Enums\OnlineExamStatus;
use App\Enums\QuestionType;
use App\Exceptions\DomainException;
use App\Models\OnlineExam;
use App\Models\OnlineExamAnswer;
use App\Models\OnlineExamAttempt;
use App\Models\OnlineExamQuestion;
use App\Models\QuestionOption;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Learning\Learner;
use App\Services\Learning\TeachingScope;
use App\Support\ActivityLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Students taking online exams, automatic and manual marking. All timing is decided by the server and the
 * correct answers are only returned once nobody can still be answering.
 */
class AttemptService
{
    public function __construct(
        private readonly Learner $learner,
        private readonly TeachingScope $teaching,
        private readonly ActivityLogger $logger,
    ) {}

    // ───────────── Student ─────────────

    /**
     * @return list<array<string, mixed>>
     */
    public function listFor(Student $student): array
    {
        $this->finalizeExpiredFor($student);

        $exams = $this->visibleTo($student)->with('subject')->withCount(['examQuestions as questions_count'])
            ->orderByDesc('starts_at')->orderByDesc('id')->get();
        $attempts = OnlineExamAttempt::query()->where('student_id', $student->id)
            ->whereIn('online_exam_id', $exams->modelKeys())->get()->keyBy('online_exam_id');

        return array_values($exams->map(fn (OnlineExam $exam): array => $this->row($exam, $attempts->get($exam->id)))->all());
    }

    /**
     * @return array<string, mixed>
     */
    public function detailFor(Student $student, int $examId): array
    {
        $this->finalizeExpiredFor($student);
        $exam = $this->examFor($student, $examId);

        return $this->row($exam, $this->attemptOf($student, $exam)) + ['instructions' => $exam->instructions];
    }

    /**
     * Start an attempt, or resume the unfinished one.
     *
     * @return array<string, mixed>
     */
    public function start(Student $student, int $examId): array
    {
        $this->finalizeExpiredFor($student);
        $exam = $this->examFor($student, $examId);

        try {
            $attempt = DB::transaction(function () use ($student, $exam): OnlineExamAttempt {
                // Serialises with changes to the exam; the unique key guarantees one attempt per student.
                $locked = OnlineExam::query()->lockForUpdate()->findOrFail($exam->id);
                $attempt = $this->attemptOf($student, $locked);

                if ($attempt !== null) {
                    return $attempt;
                }

                if ($locked->status !== OnlineExamStatus::Published || $locked->state() !== 'open' || ! $this->isEnrolledFor($student, $locked)) {
                    throw new DomainException(__('online_exams.exam_not_open'), 'exam_not_open');
                }

                $order = array_values($locked->examQuestions()->pluck('question_id')->map(fn (mixed $id): int => (int) $id)->all());

                if ($locked->randomize_questions) {
                    shuffle($order);
                }

                $now = now()->startOfSecond();
                $deadline = $now->copy()->addMinutes($locked->duration_minutes);

                return OnlineExamAttempt::query()->create([
                    'online_exam_id' => $locked->id,
                    'student_id' => $student->id,
                    'started_at' => $now,
                    'expires_at' => $deadline->min($locked->ends_at),
                    'question_order' => $order,
                    'status' => AttemptStatus::InProgress,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            $attempt = $this->attemptOf($student, $exam) ?? throw new DomainException(__('online_exams.exam_not_open'), 'exam_not_open');
        }

        if ($attempt->status !== AttemptStatus::InProgress) {
            throw new DomainException(__('online_exams.already_submitted'), 'already_submitted');
        }

        return $this->paperOf($attempt);
    }

    /**
     * @return array<string, mixed>
     */
    public function paper(Student $student, int $examId): array
    {
        $this->finalizeExpiredFor($student);
        $attempt = $this->attemptOf($student, $this->examFor($student, $examId));

        if ($attempt === null || $attempt->status !== AttemptStatus::InProgress) {
            throw (new ModelNotFoundException)->setModel(OnlineExamAttempt::class);
        }

        return $this->paperOf($attempt);
    }

    /**
     * Autosave.
     *
     * @param  list<array<string, mixed>>  $answers
     * @return array{saved: int, seconds_left: int}
     */
    public function save(Student $student, int $examId, array $answers): array
    {
        $attempt = $this->openAttempt($student, $examId);

        // The late attempt is submitted and committed before the error is raised.
        $expired = DB::transaction(function () use ($attempt, $answers): bool {
            $locked = $this->lock($attempt);

            if ($locked->status !== AttemptStatus::InProgress) {
                throw new DomainException(__('online_exams.already_submitted'), 'already_submitted');
            }

            if ($locked->isExpired()) {
                $this->finalize($locked);

                return true;
            }

            $this->write($locked, $answers);

            return false;
        });

        if ($expired) {
            throw new DomainException(__('online_exams.attempt_expired'), 'attempt_expired');
        }

        return ['saved' => count($answers), 'seconds_left' => $attempt->secondsLeft()];
    }

    /**
     * Submit; answers that arrive after the deadline (and grace) are ignored.
     *
     * @param  list<array<string, mixed>>  $answers
     * @return array<string, mixed>
     */
    public function submit(Student $student, int $examId, array $answers): array
    {
        $attempt = $this->openAttempt($student, $examId);

        DB::transaction(function () use ($attempt, $answers): void {
            $locked = $this->lock($attempt);

            if ($locked->status !== AttemptStatus::InProgress) {
                throw new DomainException(__('online_exams.already_submitted'), 'already_submitted');
            }

            if (! $locked->isExpired()) {
                $this->write($locked, $answers);
            }

            $this->finalize($locked);
        });

        return $this->result($student, $examId);
    }

    /**
     * @return array<string, mixed>
     */
    public function result(Student $student, int $examId): array
    {
        $this->finalizeExpiredFor($student);
        $exam = $this->examFor($student, $examId);
        $attempt = $this->attemptOf($student, $exam);

        if ($attempt === null || $attempt->status === AttemptStatus::InProgress) {
            throw (new ModelNotFoundException)->setModel(OnlineExamAttempt::class);
        }

        $visible = $exam->show_result && $attempt->status === AttemptStatus::Graded;

        return [
            'status' => $attempt->status->value,
            'submitted_at' => $attempt->submitted_at?->toIso8601String(),
            'total_marks' => $exam->total_marks,
            'pass_marks' => $exam->pass_marks,
            'score' => $visible ? $attempt->score : null,
            'passed' => $visible ? (float) $attempt->score >= (float) $exam->pass_marks : null,
            'answers' => $exam->answersRevealed() ? $this->answerSheet($exam, $attempt, true) : null,
        ];
    }

    // ───────────── Staff ─────────────

    /**
     * @return list<array<string, mixed>>
     */
    public function attempts(OnlineExam $exam, ?Teacher $teacher): array
    {
        $this->finalizeExpired($exam);

        $attempts = $this->staffQuery($exam, $teacher)->orderBy('started_at')->orderBy('id')->get();
        $enrollments = $this->enrollments($exam, $attempts->pluck('student_id')->all());
        $shortIds = $this->shortQuestionIds($exam);

        return array_values($attempts->map(fn (OnlineExamAttempt $a): array => $this->staffRow($a, $enrollments->get($a->student_id), $shortIds))->all());
    }

    /**
     * @return array<string, mixed>
     */
    public function attemptDetail(OnlineExam $exam, int $attemptId, ?Teacher $teacher): array
    {
        $this->finalizeExpired($exam);
        $attempt = $this->staffQuery($exam, $teacher)->findOrFail($attemptId);

        return [
            'attempt' => $this->staffRow($attempt, $this->enrollments($exam, [$attempt->student_id])->get($attempt->student_id), $this->shortQuestionIds($exam)),
            'answers' => $this->answerSheet($exam, $attempt, false),
        ];
    }

    /**
     * Mark short answers by hand.
     *
     * @param  list<array{question_id: int|string, marks_awarded: mixed}>  $rows
     * @return array<string, mixed>
     */
    public function grade(OnlineExam $exam, int $attemptId, array $rows, ?Teacher $teacher, User $actor): array
    {
        $this->finalizeExpired($exam);
        $attempt = $this->staffQuery($exam, $teacher)->findOrFail($attemptId);

        DB::transaction(function () use ($exam, $attempt, $rows, $actor): void {
            $locked = $this->lock($attempt);

            if ($locked->status === AttemptStatus::InProgress) {
                throw new DomainException(__('online_exams.attempt_in_progress'), 'attempt_in_progress');
            }

            $questions = $exam->examQuestions()->with('question')->get()->keyBy('question_id');

            foreach ($rows as $i => $row) {
                $examQuestion = $questions->get((int) $row['question_id']);

                if ($examQuestion === null || $examQuestion->question->type !== QuestionType::Short) {
                    throw ValidationException::withMessages(["answers.$i.question_id" => __('online_exams.not_a_short_question')]);
                }

                if ((float) $row['marks_awarded'] > (float) $examQuestion->marks) {
                    throw ValidationException::withMessages(["answers.$i.marks_awarded" => __('online_exams.marks_too_high', ['max' => $examQuestion->marks])]);
                }

                OnlineExamAnswer::query()->updateOrCreate(
                    ['attempt_id' => $locked->id, 'question_id' => $examQuestion->question_id],
                    ['marks_awarded' => (float) $row['marks_awarded'], 'graded_by' => $actor->id],
                );
            }

            $this->score($locked);
        });

        $this->logger->log('online_exams', 'graded', $attempt, "Marked attempt #{$attempt->id} of online exam #{$exam->id}");

        return $this->attemptDetail($exam, $attemptId, $teacher);
    }

    // ───────────── Closing ─────────────

    /** Submit every attempt whose deadline and grace have passed. Returns how many. */
    public function closeExpired(): int
    {
        return $this->finalizeMany($this->overdue(OnlineExamAttempt::query())->get());
    }

    /** The exam is closed by staff: submit everything that is still open. */
    public function finalizeAll(OnlineExam $exam): void
    {
        $this->finalizeMany($exam->attempts()->where('status', AttemptStatus::InProgress->value)->get());
    }

    private function finalizeExpired(OnlineExam $exam): void
    {
        $this->finalizeMany($this->overdue(OnlineExamAttempt::query()->where('online_exam_id', $exam->id))->get());
    }

    private function finalizeExpiredFor(Student $student): void
    {
        $this->finalizeMany($this->overdue(OnlineExamAttempt::query()->where('student_id', $student->id))->get());
    }

    /**
     * @param  Builder<OnlineExamAttempt>  $query
     * @return Builder<OnlineExamAttempt>
     */
    private function overdue(Builder $query): Builder
    {
        return $query->where('status', AttemptStatus::InProgress->value)
            ->where('expires_at', '<', now()->subSeconds(OnlineExam::GRACE_SECONDS));
    }

    /**
     * @param  Collection<int, OnlineExamAttempt>  $attempts
     */
    private function finalizeMany(Collection $attempts): int
    {
        $count = 0;

        foreach ($attempts as $attempt) {
            $count += DB::transaction(function () use ($attempt): int {
                $locked = $this->lock($attempt);

                if ($locked->status !== AttemptStatus::InProgress) {
                    return 0;
                }

                $this->finalize($locked);

                return 1;
            });
        }

        return $count;
    }

    /**
     * Mark the MCQs, give empty short answers zero and close the attempt. Call with the attempt row locked.
     */
    private function finalize(OnlineExamAttempt $attempt): void
    {
        $questions = $this->examQuestions($attempt->online_exam_id);
        $answers = $attempt->answers()->get()->keyBy('question_id');

        foreach ($questions as $questionId => $examQuestion) {
            $answer = $answers->get($questionId)
                ?? new OnlineExamAnswer(['attempt_id' => $attempt->id, 'question_id' => $questionId]);

            if ($examQuestion->question->type === QuestionType::Mcq) {
                $option = $examQuestion->question->options->firstWhere('id', $answer->question_option_id);
                $correct = $option !== null && $option->is_correct;
                $answer->is_correct = $correct;
                $answer->marks_awarded = $correct ? $examQuestion->marks : '0';
            } elseif (trim((string) $answer->answer_text) === '') {
                $answer->marks_awarded = '0';
            }

            $answer->save();
        }

        $attempt->forceFill(['submitted_at' => now()->min($attempt->expires_at)]);
        $this->score($attempt);
    }

    /** Total of the awarded marks; graded once no answer is waiting. */
    private function score(OnlineExamAttempt $attempt): void
    {
        $answers = OnlineExamAnswer::query()->where('attempt_id', $attempt->id)->get();

        $attempt->score = number_format((float) $answers->sum(fn (OnlineExamAnswer $a): float => (float) $a->marks_awarded), 2, '.', '');
        $attempt->status = $answers->contains(fn (OnlineExamAnswer $a): bool => $a->marks_awarded === null)
            ? AttemptStatus::Submitted
            : AttemptStatus::Graded;
        $attempt->save();
    }

    /**
     * @param  list<array<string, mixed>>  $answers
     */
    private function write(OnlineExamAttempt $attempt, array $answers): void
    {
        if ($answers === []) {
            return;
        }

        $questions = $this->examQuestions($attempt->online_exam_id);

        foreach ($answers as $i => $row) {
            $questionId = (int) $row['question_id'];
            $examQuestion = $questions->get($questionId);

            if ($examQuestion === null || ! in_array($questionId, $attempt->question_order, true)) {
                throw ValidationException::withMessages(["answers.$i.question_id" => __('online_exams.question_not_in_exam')]);
            }

            $optionId = null;
            $text = null;

            if ($examQuestion->question->type === QuestionType::Mcq) {
                $optionId = empty($row['question_option_id']) ? null : (int) $row['question_option_id'];

                if ($optionId !== null && ! $examQuestion->question->options->contains('id', $optionId)) {
                    throw ValidationException::withMessages(["answers.$i.question_option_id" => __('online_exams.invalid_option')]);
                }
            } else {
                $text = isset($row['answer_text']) ? (string) $row['answer_text'] : null;
            }

            OnlineExamAnswer::query()->updateOrCreate(
                ['attempt_id' => $attempt->id, 'question_id' => $questionId],
                ['question_option_id' => $optionId, 'answer_text' => $text],
            );
        }
    }

    /**
     * @return Collection<int, OnlineExamQuestion> keyed by question id, in exam order
     */
    private function examQuestions(int $examId): Collection
    {
        return OnlineExamQuestion::query()->with('question.options')->where('online_exam_id', $examId)
            ->orderBy('sort_order')->orderBy('id')->get()->keyBy('question_id');
    }

    private function lock(OnlineExamAttempt $attempt): OnlineExamAttempt
    {
        return OnlineExamAttempt::query()->lockForUpdate()->findOrFail($attempt->id);
    }

    /** The student's attempt of this exam, which must exist. */
    private function openAttempt(Student $student, int $examId): OnlineExamAttempt
    {
        return $this->attemptOf($student, $this->examFor($student, $examId))
            ?? throw (new ModelNotFoundException)->setModel(OnlineExamAttempt::class);
    }

    private function attemptOf(Student $student, OnlineExam $exam): ?OnlineExamAttempt
    {
        return OnlineExamAttempt::query()->where('online_exam_id', $exam->id)->where('student_id', $student->id)->first();
    }

    /**
     * Published or closed exams of the student's class and section, plus any they have attempted.
     *
     * @return Builder<OnlineExam>
     */
    private function visibleTo(Student $student): Builder
    {
        $enrollment = $this->learner->enrollment($student);

        return OnlineExam::query()->whereIn('status', [OnlineExamStatus::Published->value, OnlineExamStatus::Closed->value])
            ->where(function (Builder $q) use ($student, $enrollment): void {
                $q->whereHas('attempts', fn (Builder $a) => $a->where('student_id', $student->id));

                if ($enrollment !== null) {
                    $q->orWhere(fn (Builder $own) => $this->forEnrollment($own, $enrollment));
                }
            });
    }

    /**
     * @param  Builder<OnlineExam>  $query
     */
    private function forEnrollment(Builder $query, StudentEnrollment $enrollment): void
    {
        $query->where('academic_session_id', $enrollment->academic_session_id)->where('school_class_id', $enrollment->school_class_id)
            ->where(fn (Builder $s) => $s->whereDoesntHave('sections')
                ->orWhereHas('sections', fn (Builder $w) => $w->where('sections.id', $enrollment->section_id)));
    }

    private function isEnrolledFor(Student $student, OnlineExam $exam): bool
    {
        $enrollment = $this->learner->enrollment($student);

        if ($enrollment === null) {
            return false;
        }

        $query = OnlineExam::query()->whereKey($exam->id);
        $this->forEnrollment($query, $enrollment);

        return $query->exists();
    }

    private function examFor(Student $student, int $examId): OnlineExam
    {
        return $this->visibleTo($student)->with('subject')->withCount(['examQuestions as questions_count'])->findOrFail($examId);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(OnlineExam $exam, ?OnlineExamAttempt $attempt): array
    {
        return [
            'id' => $exam->id,
            'title' => $exam->title,
            'subject' => ['id' => $exam->subject->id, 'name' => $exam->subject->name, 'name_bn' => $exam->subject->name_bn],
            'starts_at' => $exam->starts_at->toIso8601String(),
            'ends_at' => $exam->ends_at->toIso8601String(),
            'duration_minutes' => $exam->duration_minutes,
            'total_marks' => $exam->total_marks,
            'pass_marks' => $exam->pass_marks,
            'questions_count' => (int) $exam->getAttribute('questions_count'),
            'state' => $exam->state(),
            'attempt' => $attempt === null ? null : [
                'id' => $attempt->id,
                'status' => $attempt->status->value,
                'score' => $exam->show_result && $attempt->status === AttemptStatus::Graded ? $attempt->score : null,
            ],
        ];
    }

    /**
     * The question paper of a running attempt. It never says which option is correct.
     *
     * @return array<string, mixed>
     */
    private function paperOf(OnlineExamAttempt $attempt): array
    {
        $exam = OnlineExam::query()->findOrFail($attempt->online_exam_id);
        $questions = $this->examQuestions($exam->id);
        $answers = $attempt->answers()->get()->keyBy('question_id');
        $list = [];

        foreach ($attempt->question_order as $questionId) {
            $examQuestion = $questions->get($questionId);

            if ($examQuestion === null) {
                continue;
            }

            $answer = $answers->get($questionId);
            $list[] = [
                'question_id' => $questionId,
                'body' => $examQuestion->question->body,
                'type' => $examQuestion->question->type->value,
                'marks' => $examQuestion->marks,
                'options' => array_values($examQuestion->question->options
                    ->map(fn (QuestionOption $o): array => ['id' => $o->id, 'text' => $o->text])->all()),
                'selected_option_id' => $answer?->question_option_id,
                'answer_text' => $answer?->answer_text,
            ];
        }

        return [
            'attempt_id' => $attempt->id,
            'exam' => [
                'id' => $exam->id,
                'title' => $exam->title,
                'instructions' => $exam->instructions,
                'total_marks' => $exam->total_marks,
                'duration_minutes' => $exam->duration_minutes,
            ],
            'expires_at' => $attempt->expires_at->toIso8601String(),
            'server_time' => now()->toIso8601String(),
            'seconds_left' => $attempt->secondsLeft(),
            'questions' => $list,
        ];
    }

    /**
     * Every question with the student's answer and the marking (staff, or the student once revealed).
     *
     * @return list<array<string, mixed>>
     */
    private function answerSheet(OnlineExam $exam, OnlineExamAttempt $attempt, bool $withExplanation): array
    {
        $questions = $this->examQuestions($exam->id);
        $answers = $attempt->answers()->get()->keyBy('question_id');
        $rows = [];

        foreach ($attempt->question_order as $questionId) {
            $examQuestion = $questions->get($questionId);

            if ($examQuestion === null) {
                continue;
            }

            $answer = $answers->get($questionId);
            $row = [
                'question_id' => $questionId,
                'body' => $examQuestion->question->body,
                'type' => $examQuestion->question->type->value,
                'marks' => $examQuestion->marks,
                'options' => array_values($examQuestion->question->options
                    ->map(fn (QuestionOption $o): array => ['id' => $o->id, 'text' => $o->text, 'is_correct' => $o->is_correct])->all()),
                'selected_option_id' => $answer?->question_option_id,
                'answer_text' => $answer?->answer_text,
                'is_correct' => $answer?->is_correct,
                'marks_awarded' => $answer?->marks_awarded,
            ];

            $rows[] = $withExplanation ? $row + ['explanation' => $examQuestion->question->explanation] : $row;
        }

        return $rows;
    }

    /**
     * Attempts of an exam; a teacher only sees the students of their own sections.
     *
     * @return Builder<OnlineExamAttempt>
     */
    private function staffQuery(OnlineExam $exam, ?Teacher $teacher): Builder
    {
        $query = OnlineExamAttempt::query()->with(['student', 'answers'])->where('online_exam_id', $exam->id);

        if ($teacher !== null) {
            $sections = $this->teaching->sectionIds($teacher, (int) $exam->school_class_id, (int) $exam->subject_id);

            $query->whereIn('student_id', StudentEnrollment::query()->select('student_id')
                ->where('academic_session_id', $exam->academic_session_id)->whereIn('section_id', $sections));
        }

        return $query;
    }

    /**
     * @param  array<int, mixed>  $studentIds
     * @return BaseCollection<int, StudentEnrollment>
     */
    private function enrollments(OnlineExam $exam, array $studentIds): BaseCollection
    {
        return StudentEnrollment::query()->with('section')->where('academic_session_id', $exam->academic_session_id)
            ->whereIn('student_id', $studentIds)->get()->keyBy('student_id');
    }

    /**
     * @return list<int>
     */
    private function shortQuestionIds(OnlineExam $exam): array
    {
        return array_values($this->examQuestions($exam->id)
            ->filter(fn (OnlineExamQuestion $q): bool => $q->question->type === QuestionType::Short)
            ->map(fn (OnlineExamQuestion $q): int => (int) $q->question_id)->values()->all());
    }

    /**
     * @param  list<int>  $shortIds
     * @return array<string, mixed>
     */
    private function staffRow(OnlineExamAttempt $attempt, ?StudentEnrollment $enrollment, array $shortIds): array
    {
        $student = $attempt->student;

        return [
            'id' => $attempt->id,
            'student' => ['id' => $student->id, 'name' => $student->name, 'name_bn' => $student->name_bn, 'student_uid' => $student->student_uid],
            'roll_no' => $enrollment?->roll_no,
            'section' => $enrollment === null ? null : ['id' => $enrollment->section->id, 'name' => $enrollment->section->name],
            'status' => $attempt->status->value,
            'started_at' => $attempt->started_at->toIso8601String(),
            'submitted_at' => $attempt->submitted_at?->toIso8601String(),
            'score' => $attempt->score,
            'needs_grading' => $attempt->status === AttemptStatus::Submitted
                && $attempt->answers->contains(fn (OnlineExamAnswer $a): bool => $a->marks_awarded === null && in_array((int) $a->question_id, $shortIds, true)),
        ];
    }
}
