<?php

namespace App\Services\OnlineExams;

use App\Enums\OnlineExamStatus;
use App\Exceptions\DomainException;
use App\Models\AcademicSession;
use App\Models\OnlineExam;
use App\Models\Question;
use App\Models\Section;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Learning\TeachingScope;
use App\Support\ActivityLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Online exam setup by staff: details, questions, publishing and closing. A teacher sees exams of their
 * class + subject (and sections) in the current session and changes only the ones they created.
 */
class OnlineExamService
{
    private const RELATIONS = ['academicSession', 'schoolClass', 'subject', 'sections', 'creator'];

    public function __construct(
        private readonly StaffScope $scope,
        private readonly TeachingScope $teaching,
        private readonly AttemptService $attempts,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, OnlineExam>
     */
    public function paginate(array $filters, ?string $search, int $perPage, ?Teacher $teacher): LengthAwarePaginator
    {
        $query = $this->query($teacher)
            ->when($search, fn (Builder $q, string $term) => $q->where('title', 'like', "%$term%"));

        foreach (['status', 'school_class_id', 'subject_id'] as $column) {
            if (! empty($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }

        return $query->orderByDesc('starts_at')->orderByDesc('id')->paginate($perPage);
    }

    public function find(int $id, ?Teacher $teacher): OnlineExam
    {
        return $this->query($teacher)->findOrFail($id);
    }

    public function detail(int $id, ?Teacher $teacher): OnlineExam
    {
        return $this->find($id, $teacher)->load('examQuestions.question');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?Teacher $teacher, User $actor): OnlineExam
    {
        $session = $this->teaching->currentSession();
        $fields = $this->fields($data, $teacher);

        $exam = DB::transaction(function () use ($data, $fields, $teacher, $session, $actor): OnlineExam {
            $exam = OnlineExam::query()->create($fields + [
                'academic_session_id' => $session->id,
                'total_marks' => 0,
                'status' => OnlineExamStatus::Draft,
                'created_by' => $actor->id,
            ]);
            $exam->sections()->sync($this->sections($data, $teacher, $fields['school_class_id'], $fields['subject_id']));

            return $exam;
        });

        $this->logger->log('online_exams', 'created', $exam, "Created online exam #{$exam->id}");

        return $this->detail($exam->id, $teacher);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(OnlineExam $exam, array $data, ?Teacher $teacher): OnlineExam
    {
        $this->assertOwn($exam, $teacher);
        $fields = $this->fields($data, $teacher);

        DB::transaction(function () use ($exam, $data, $fields, $teacher): void {
            $locked = $this->lock($exam);
            $sections = $this->sections($data, $teacher, $fields['school_class_id'], $fields['subject_id']);
            $current = $locked->sections()->pluck('sections.id')->map(fn (mixed $id): int => (int) $id)->sort()->values()->all();

            $moved = $fields['school_class_id'] !== (int) $locked->school_class_id || $fields['subject_id'] !== (int) $locked->subject_id;
            $sectionsChanged = collect($sections)->sort()->values()->all() !== $current;

            if (($moved || $sectionsChanged) && $locked->attempts()->exists()) {
                throw new DomainException(__('online_exams.exam_has_attempts'), 'exam_has_attempts');
            }

            if ($moved) {
                if ($locked->status !== OnlineExamStatus::Draft) {
                    throw new DomainException(__('online_exams.exam_published'), 'exam_published');
                }

                // The questions belonged to the old class and subject.
                $locked->examQuestions()->delete();
                $locked->total_marks = '0';
            }

            if ($locked->status === OnlineExamStatus::Published && $fields['pass_marks'] > (float) $locked->total_marks) {
                throw ValidationException::withMessages(['pass_marks' => __('online_exams.pass_marks_too_high', ['total' => $locked->total_marks])]);
            }

            $locked->fill($fields)->save();
            $locked->sections()->sync($sections);
        });

        $this->logger->log('online_exams', 'updated', $exam, "Updated online exam #{$exam->id}");

        return $this->detail($exam->id, $teacher);
    }

    public function delete(OnlineExam $exam, ?Teacher $teacher): void
    {
        $this->assertOwn($exam, $teacher);

        DB::transaction(function () use ($exam): void {
            $locked = $this->lock($exam);

            if ($locked->attempts()->exists()) {
                throw new DomainException(__('online_exams.exam_has_attempts'), 'exam_has_attempts');
            }

            // Release the questions and sections so they can be removed later.
            $locked->examQuestions()->delete();
            $locked->sections()->detach();
            $locked->delete();
        });

        $this->logger->log('online_exams', 'deleted', $exam, "Deleted online exam #{$exam->id}");
    }

    /**
     * Replace the questions in the given order.
     *
     * @param  list<array{question_id: int|string, marks?: mixed}>  $rows
     */
    public function setQuestions(OnlineExam $exam, array $rows, ?Teacher $teacher): OnlineExam
    {
        $this->assertOwn($exam, $teacher);

        DB::transaction(function () use ($exam, $rows): void {
            $locked = $this->lock($exam);

            if ($locked->attempts()->exists()) {
                throw new DomainException(__('online_exams.exam_has_attempts'), 'exam_has_attempts');
            }

            if ($locked->status === OnlineExamStatus::Closed) {
                throw new DomainException(__('online_exams.exam_closed'), 'exam_closed');
            }

            $questions = Question::query()->whereIn('id', array_map(fn (array $r): int => (int) $r['question_id'], $rows))
                ->where('school_class_id', $locked->school_class_id)->where('subject_id', $locked->subject_id)
                ->where('is_active', true)->get()->keyBy('id');

            $total = 0.0;
            $insert = [];

            foreach ($rows as $i => $row) {
                $question = $questions->get((int) $row['question_id']);

                if ($question === null) {
                    throw ValidationException::withMessages(["questions.$i.question_id" => __('online_exams.question_not_usable')]);
                }

                $marks = isset($row['marks']) && $row['marks'] !== '' ? (float) $row['marks'] : (float) $question->marks;
                $total += $marks;
                $insert[] = ['question_id' => $question->id, 'marks' => $marks, 'sort_order' => $i + 1];
            }

            $total = round($total, 2);

            if ($locked->status === OnlineExamStatus::Published) {
                if ($insert === []) {
                    throw ValidationException::withMessages(['questions' => __('online_exams.exam_has_no_questions')]);
                }

                if ((float) $locked->pass_marks > $total) {
                    throw ValidationException::withMessages(['questions' => __('online_exams.pass_marks_too_high', ['total' => number_format($total, 2, '.', '')])]);
                }
            }

            $locked->examQuestions()->delete();

            foreach ($insert as $row) {
                $locked->examQuestions()->create($row);
            }

            $locked->update(['total_marks' => $total]);
        });

        $this->logger->log('online_exams', 'questions_set', $exam, "Set questions of online exam #{$exam->id}");

        return $this->detail($exam->id, $teacher);
    }

    public function publish(OnlineExam $exam, ?Teacher $teacher): OnlineExam
    {
        $this->assertOwn($exam, $teacher);

        DB::transaction(function () use ($exam): void {
            $locked = $this->lock($exam);

            if ($locked->status === OnlineExamStatus::Published) {
                throw new DomainException(__('online_exams.exam_wrong_status'), 'exam_wrong_status');
            }

            if (! $locked->examQuestions()->exists()) {
                throw new DomainException(__('online_exams.exam_has_no_questions'), 'exam_has_no_questions', 422);
            }

            if ((float) $locked->pass_marks > (float) $locked->total_marks) {
                throw new DomainException(__('online_exams.pass_marks_too_high', ['total' => $locked->total_marks]), 'pass_marks_too_high', 422);
            }

            if ($locked->ends_at->lte(now())) {
                throw new DomainException(__('online_exams.exam_end_in_past'), 'exam_end_in_past', 422);
            }

            $locked->forceFill(['status' => OnlineExamStatus::Published])->save();
        });

        return $this->changed($exam, OnlineExamStatus::Published, $teacher);
    }

    public function unpublish(OnlineExam $exam, ?Teacher $teacher): OnlineExam
    {
        $this->assertOwn($exam, $teacher);

        DB::transaction(function () use ($exam): void {
            // Locked so no student can start between the check and the change.
            $locked = $this->lock($exam);

            if ($locked->status === OnlineExamStatus::Draft) {
                throw new DomainException(__('online_exams.exam_wrong_status'), 'exam_wrong_status');
            }

            if ($locked->attempts()->exists()) {
                throw new DomainException(__('online_exams.exam_has_attempts'), 'exam_has_attempts');
            }

            $locked->forceFill(['status' => OnlineExamStatus::Draft])->save();
        });

        return $this->changed($exam, OnlineExamStatus::Draft, $teacher);
    }

    /**
     * End the exam now: unfinished attempts are submitted with what was saved.
     */
    public function close(OnlineExam $exam, ?Teacher $teacher): OnlineExam
    {
        $this->assertOwn($exam, $teacher);

        DB::transaction(function () use ($exam): void {
            $locked = $this->lock($exam);

            if ($locked->status !== OnlineExamStatus::Published) {
                throw new DomainException(__('online_exams.exam_wrong_status'), 'exam_wrong_status');
            }

            if ($locked->starts_at->lt(now()) && $locked->ends_at->gt(now())) {
                $locked->forceFill(['ends_at' => now()]);
            }

            $locked->forceFill(['status' => OnlineExamStatus::Closed])->save();
        });

        $this->attempts->finalizeAll($exam);

        return $this->changed($exam, OnlineExamStatus::Closed, $teacher);
    }

    private function changed(OnlineExam $exam, OnlineExamStatus $status, ?Teacher $teacher): OnlineExam
    {
        $this->logger->log('online_exams', $status->value, $exam, "Online exam #{$exam->id} is now {$status->value}");

        return $this->detail($exam->id, $teacher);
    }

    private function lock(OnlineExam $exam): OnlineExam
    {
        return OnlineExam::query()->lockForUpdate()->findOrFail($exam->id);
    }

    private function assertOwn(OnlineExam $exam, ?Teacher $teacher): void
    {
        if ($teacher !== null && $exam->created_by !== $teacher->user_id) {
            throw new DomainException(__('online_exams.not_your_exam'), 'not_your_exam', 403);
        }
    }

    /**
     * @return Builder<OnlineExam>
     */
    private function query(?Teacher $teacher): Builder
    {
        $query = OnlineExam::query()->with(self::RELATIONS)->withCount(['examQuestions as questions_count', 'attempts']);

        if ($teacher === null) {
            return $query;
        }

        $pairs = $this->scope->pairs($teacher);

        return $query->where('academic_session_id', AcademicSession::current()->id ?? 0)->where(function (Builder $q) use ($pairs): void {
            if ($pairs->isEmpty()) {
                $q->whereRaw('1 = 0');
            }

            foreach ($pairs as $pair) {
                $q->orWhere(fn (Builder $one) => $one->where('school_class_id', $pair['class_id'])->where('subject_id', $pair['subject_id'])
                    ->where(fn (Builder $s) => $s->whereDoesntHave('sections')->orWhereHas('sections', fn (Builder $w) => $w->whereIn('sections.id', $pair['section_ids']))));
            }
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{school_class_id: int, subject_id: int, title: string, instructions: string|null, starts_at: Carbon, ends_at: Carbon, duration_minutes: int, pass_marks: float, randomize_questions: bool, show_result: bool}
     */
    private function fields(array $data, ?Teacher $teacher): array
    {
        $classId = (int) $data['school_class_id'];
        $subjectId = (int) $data['subject_id'];
        $this->scope->assertPair($teacher, $classId, $subjectId);
        $timezone = (string) config('app.timezone');

        return [
            'school_class_id' => $classId,
            'subject_id' => $subjectId,
            'title' => (string) $data['title'],
            'instructions' => isset($data['instructions']) ? (string) $data['instructions'] : null,
            'starts_at' => Carbon::parse((string) $data['starts_at'])->setTimezone($timezone),
            'ends_at' => Carbon::parse((string) $data['ends_at'])->setTimezone($timezone),
            'duration_minutes' => (int) $data['duration_minutes'],
            'pass_marks' => (float) $data['pass_marks'],
            'randomize_questions' => (bool) ($data['randomize_questions'] ?? false),
            'show_result' => (bool) ($data['show_result'] ?? true),
        ];
    }

    /**
     * The sections to store; none = the whole class. A teacher who does not teach every section of the class
     * gets their own sections when none are chosen.
     *
     * @param  array<string, mixed>  $data
     * @return list<int>
     */
    private function sections(array $data, ?Teacher $teacher, int $classId, int $subjectId): array
    {
        $ids = array_values(array_unique(array_map('intval', $data['section_ids'] ?? [])));

        if ($ids !== [] && Section::query()->whereIn('id', $ids)->where('school_class_id', $classId)->count() !== count($ids)) {
            throw ValidationException::withMessages(['section_ids' => __('online_exams.section_class_mismatch')]);
        }

        if ($teacher === null) {
            return $ids;
        }

        $own = $this->teaching->sectionIds($teacher, $classId, $subjectId);

        if ($ids !== [] && array_diff($ids, $own) !== []) {
            throw $this->teaching->notYours();
        }

        return $ids === [] && ! $this->scope->coversClass($own, $classId) ? $own : $ids;
    }
}
