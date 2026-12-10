<?php

namespace App\Services\OnlineExams;

use App\Enums\QuestionType;
use App\Exceptions\DomainException;
use App\Models\AcademicSession;
use App\Models\ClassSubject;
use App\Models\OnlineExamAttempt;
use App\Models\Question;
use App\Models\QuestionCategory;
use App\Models\QuestionOption;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherSubjectAssignment;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Question categories and questions (spec §16). A `$teacher` argument limits reads to their classes and
 * subjects and writes to their own records.
 */
class QuestionBankService
{
    private const RELATIONS = ['category', 'schoolClass', 'subject', 'options', 'creator'];

    public function __construct(
        private readonly StaffScope $scope,
        private readonly ActivityLogger $logger,
    ) {}

    // ───────────── Categories ─────────────

    /**
     * @return Collection<int, QuestionCategory>
     */
    public function categories(?Teacher $teacher): Collection
    {
        $query = QuestionCategory::query()->with(['subject', 'schoolClass'])->withCount('questions')->orderBy('name')->orderBy('id');

        if ($teacher !== null) {
            $pairs = $this->scope->pairs($teacher);
            $classIds = $pairs->pluck('class_id')->unique()->all();
            $subjectIds = $pairs->pluck('subject_id')->unique()->all();

            $query->where(fn (Builder $q) => $q->where('created_by', $teacher->user_id)->orWhere(fn (Builder $shared) => $shared
                ->where(fn (Builder $c) => $c->whereNull('school_class_id')->orWhereIn('school_class_id', $classIds))
                ->where(fn (Builder $s) => $s->whereNull('subject_id')->orWhereIn('subject_id', $subjectIds))));
        }

        return $query->get();
    }

    public function category(int $id, ?Teacher $teacher): QuestionCategory
    {
        return $this->categories($teacher)->firstWhere('id', $id)
            ?? throw (new ModelNotFoundException)->setModel(QuestionCategory::class, [$id]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveCategory(?QuestionCategory $category, array $data, ?Teacher $teacher, User $actor): QuestionCategory
    {
        if ($category !== null) {
            $this->assertOwn($category->created_by, $teacher);
        }

        $classId = empty($data['school_class_id']) ? null : (int) $data['school_class_id'];
        $subjectId = empty($data['subject_id']) ? null : (int) $data['subject_id'];

        if ($teacher !== null && ($classId !== null || $subjectId !== null)) {
            $allowed = $this->scope->pairs($teacher)->contains(
                fn (array $p): bool => ($classId === null || $p['class_id'] === $classId) && ($subjectId === null || $p['subject_id'] === $subjectId),
            );

            if (! $allowed) {
                throw new DomainException(__('learning.not_your_subject'), 'not_your_subject', 403);
            }
        }

        $category ??= new QuestionCategory(['created_by' => $actor->id]);
        $category->fill(['name' => $data['name'], 'subject_id' => $subjectId, 'school_class_id' => $classId])->save();

        $this->logger->log('online_exams', 'category_saved', $category, "Saved question category #{$category->id}");

        return $this->category($category->id, $teacher);
    }

    public function deleteCategory(QuestionCategory $category, ?Teacher $teacher): void
    {
        $this->assertOwn($category->created_by, $teacher);

        if ($category->questions()->exists()) {
            throw new DomainException(__('messages.in_use', ['usage' => __('online_exams.usage_questions')]), 'in_use');
        }

        $category->delete();

        $this->logger->log('online_exams', 'category_deleted', $category, "Deleted question category #{$category->id}");
    }

    // ───────────── Questions ─────────────

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Question>
     */
    public function paginate(array $filters, ?string $search, int $perPage, ?Teacher $teacher): LengthAwarePaginator
    {
        $query = $this->query($teacher)
            ->when($search, fn (Builder $q, string $term) => $q->where('body', 'like', "%$term%"));

        foreach (['question_category_id', 'subject_id', 'school_class_id', 'type', 'difficulty'] as $column) {
            if (! empty($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }

        $active = $filters['is_active'] ?? null;

        if ($active !== null && $active !== '') {
            $query->where('is_active', filter_var($active, FILTER_VALIDATE_BOOLEAN));
        }

        return $query->latest('id')->paginate($perPage);
    }

    public function find(int $id, ?Teacher $teacher): Question
    {
        return $this->query($teacher)->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?Teacher $teacher, User $actor): Question
    {
        $fields = $this->fields($data, $teacher);

        $question = DB::transaction(function () use ($data, $fields, $actor): Question {
            $question = Question::query()->create($fields + ['created_by' => $actor->id]);
            $this->syncOptions($question, $this->options($data, $question->type));

            return $question;
        });

        $this->logger->log('online_exams', 'question_created', $question, "Created question #{$question->id}");

        return $this->find($question->id, $teacher);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Question $question, array $data, ?Teacher $teacher): Question
    {
        $this->assertOwn($question->created_by, $teacher);
        $fields = $this->fields($data, $teacher, $question);
        $type = QuestionType::from((string) $data['type']);
        $options = $this->options($data, $type);

        DB::transaction(function () use ($question, $fields, $options, $type): void {
            $current = array_values($question->options()->get()
                ->map(fn (QuestionOption $o): array => ['text' => $o->text, 'is_correct' => $o->is_correct])->all());
            $optionsChanged = $current !== $options;

            // A question already in an exam stays with its class and subject; once attempted, its marking is frozen.
            $moved = (int) $fields['school_class_id'] !== (int) $question->school_class_id
                || (int) $fields['subject_id'] !== (int) $question->subject_id;
            $marking = $type !== $question->type || (float) $fields['marks'] !== (float) $question->marks || $optionsChanged;

            if (($moved && $question->examUses()->exists()) || ($marking && $question->isAttempted())) {
                throw new DomainException(__('online_exams.question_in_use'), 'question_in_use');
            }

            $question->fill($fields)->save();

            if ($optionsChanged) {
                $this->syncOptions($question, $options);
            }
        });

        $this->logger->log('online_exams', 'question_updated', $question, "Updated question #{$question->id}");

        return $this->find($question->id, $teacher);
    }

    public function delete(Question $question, ?Teacher $teacher): void
    {
        $this->assertOwn($question->created_by, $teacher);

        // Deleting an exam releases its questions, so any remaining use is a live one.
        if ($question->examUses()->exists()) {
            throw new DomainException(__('online_exams.question_in_use'), 'question_in_use');
        }

        $question->delete();

        $this->logger->log('online_exams', 'question_deleted', $question, "Deleted question #{$question->id}");
    }

    // ───────────── Options for the forms ─────────────

    /**
     * Classes with the subjects and sections this user may write for (current session for teachers).
     *
     * @return list<array<string, mixed>>
     */
    public function formOptions(?Teacher $teacher): array
    {
        if ($teacher === null) {
            $classes = SchoolClass::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();
            $links = ClassSubject::query()->get(['school_class_id', 'subject_id'])->groupBy('school_class_id');
            $subjects = Subject::query()->where('is_active', true)->orderBy('name')->get();
            $sections = Section::query()->where('is_active', true)->with('shift')->orderBy('name')->get()->groupBy('school_class_id');

            $rows = [];

            foreach ($classes as $class) {
                $subjectIds = $links->get($class->id)?->pluck('subject_id')->all() ?? [];
                $rows[] = $this->optionRow($class, $subjects->whereIn('id', $subjectIds), $sections->get($class->id) ?? collect());
            }

            return $rows;
        }

        $session = AcademicSession::current();

        if ($session === null) {
            return [];
        }

        $assignments = TeacherSubjectAssignment::query()->with(['section.shift', 'section.schoolClass', 'subject'])
            ->where('academic_session_id', $session->id)->where('teacher_id', $teacher->id)->get();

        $byClass = $assignments->groupBy(fn (TeacherSubjectAssignment $a): int => (int) $a->section->school_class_id)
            ->sortBy(fn (BaseCollection $group): int => (int) $group->firstOrFail()->section->schoolClass->sort_order);

        $rows = [];

        foreach ($byClass as $group) {
            $rows[] = $this->optionRow(
                $group->firstOrFail()->section->schoolClass,
                $group->map(fn (TeacherSubjectAssignment $a): Subject => $a->subject)->unique('id')->sortBy('name'),
                $group->map(fn (TeacherSubjectAssignment $a): Section => $a->section)->unique('id')->sortBy('name'),
            );
        }

        return $rows;
    }

    /**
     * @param  BaseCollection<int, Subject>  $subjects
     * @param  BaseCollection<int, Section>  $sections
     * @return array<string, mixed>
     */
    private function optionRow(SchoolClass $class, BaseCollection $subjects, BaseCollection $sections): array
    {
        $repeated = $sections->countBy('name')->filter(fn (int $n): bool => $n > 1);

        return [
            'id' => $class->id,
            'name' => $class->name,
            'name_bn' => $class->name_bn,
            'subjects' => array_values($subjects->map(fn (Subject $s): array => ['id' => $s->id, 'name' => $s->name, 'name_bn' => $s->name_bn])->all()),
            'sections' => array_values($sections->map(fn (Section $s): array => [
                'id' => $s->id,
                // Shifts may reuse a section name.
                'name' => $repeated->has($s->name) && $s->shift !== null ? "{$s->name} ({$s->shift->name})" : $s->name,
            ])->all()),
        ];
    }

    /**
     * @return Builder<Question>
     */
    private function query(?Teacher $teacher): Builder
    {
        $query = Question::query()->with(self::RELATIONS)->withExists([
            'examUses as attempted' => fn (Builder $q) => $q->whereIn('online_exam_id', OnlineExamAttempt::query()->select('online_exam_id')),
            'examUses as used',
        ]);

        if ($teacher !== null) {
            $this->scope->limit($query, $teacher);
        }

        return $query;
    }

    private function assertOwn(?int $createdBy, ?Teacher $teacher): void
    {
        if ($teacher !== null && $createdBy !== $teacher->user_id) {
            throw new DomainException(__('online_exams.not_your_question'), 'not_your_question', 403);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function fields(array $data, ?Teacher $teacher, ?Question $question = null): array
    {
        $classId = (int) $data['school_class_id'];
        $subjectId = (int) $data['subject_id'];

        // An admin may keep the same class + subject even if the class-subject link has been removed since.
        if ($question === null || $teacher !== null || $classId !== (int) $question->school_class_id || $subjectId !== (int) $question->subject_id) {
            $this->scope->assertPair($teacher, $classId, $subjectId);
        }

        $categoryId = empty($data['question_category_id']) ? null : (int) $data['question_category_id'];

        if ($categoryId !== null) {
            $category = QuestionCategory::query()->findOrFail($categoryId);

            if (($category->school_class_id !== null && (int) $category->school_class_id !== $classId)
                || ($category->subject_id !== null && (int) $category->subject_id !== $subjectId)) {
                throw ValidationException::withMessages(['question_category_id' => __('online_exams.category_mismatch')]);
            }
        }

        return [
            'question_category_id' => $categoryId,
            'school_class_id' => $classId,
            'subject_id' => $subjectId,
            'type' => $data['type'],
            'body' => $data['body'],
            'marks' => $data['marks'],
            'difficulty' => $data['difficulty'],
            'explanation' => $data['explanation'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array{text: string, is_correct: bool}>
     */
    private function options(array $data, QuestionType $type): array
    {
        if ($type !== QuestionType::Mcq) {
            return [];
        }

        return array_values(array_map(fn (array $o): array => [
            'text' => (string) $o['text'],
            'is_correct' => filter_var($o['is_correct'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ], $data['options'] ?? []));
    }

    /**
     * @param  list<array{text: string, is_correct: bool}>  $options
     */
    private function syncOptions(Question $question, array $options): void
    {
        $question->options()->delete();

        foreach ($options as $i => $option) {
            $question->options()->create($option + ['sort_order' => $i + 1]);
        }
    }
}
