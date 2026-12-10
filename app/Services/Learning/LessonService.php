<?php

namespace App\Services\Learning;

use App\Enums\EnrollmentStatus;
use App\Enums\LessonStatus;
use App\Enums\MaterialType;
use App\Exceptions\DomainException;
use App\Http\Resources\Academic\SectionBrief;
use App\Models\Chapter;
use App\Models\Document;
use App\Models\Lesson;
use App\Models\LessonCompletion;
use App\Models\LessonDownload;
use App\Models\LessonMaterial;
use App\Models\Section;
use App\Models\StudentEnrollment;
use App\Models\Teacher;
use App\Models\Topic;
use App\Models\User;
use App\Services\Documents\DocumentService;
use App\Support\ActivityLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Lessons and their materials (spec §7): section access, scheduling, download and completion tracking.
 * A `$teacher` argument limits every read and write to that teacher's own lessons and assignments.
 */
class LessonService
{
    private const RELATIONS = ['schoolClass', 'subject', 'teacher.user', 'chapter', 'topic', 'sections.schoolClass', 'sections.shift'];

    public function __construct(
        private readonly TeachingScope $scope,
        private readonly DocumentService $documents,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Lesson>
     */
    public function paginate(array $filters, ?string $search, int $perPage, ?Teacher $teacher): LengthAwarePaginator
    {
        $query = $this->searched(Lesson::query()->with(self::RELATIONS)->withCount('materials'), $filters, $search);

        if ($teacher !== null) {
            $query->where('teacher_id', $teacher->id);
        }

        if (! empty($filters['school_class_id'])) {
            $query->where('school_class_id', (int) $filters['school_class_id']);
        }

        if (! empty($filters['section_id'])) {
            $sectionId = (int) $filters['section_id'];
            $classId = (int) Section::query()->whereKey($sectionId)->value('school_class_id');
            $query->where(fn (Builder $q) => $q->whereHas('sections', fn (Builder $s) => $s->where('sections.id', $sectionId))
                ->orWhere(fn (Builder $whole) => $whole->whereDoesntHave('sections')->where('school_class_id', $classId)));
        }

        match ($filters['state'] ?? null) {
            'draft', 'archived' => $query->where('status', $filters['state']),
            'scheduled' => $query->where('status', LessonStatus::Published->value)->where('publish_at', '>', now()),
            'published' => $query->where('status', LessonStatus::Published->value)->where(fn (Builder $q) => $q->whereNull('publish_at')->orWhere('publish_at', '<=', now())),
            default => null,
        };

        return $query->latest('id')->paginate($perPage);
    }

    /**
     * A lesson with its materials and download counts (staff view).
     */
    public function find(int $id, ?Teacher $teacher): Lesson
    {
        $query = Lesson::query()->with(self::RELATIONS)->withCount('materials')
            ->with(['materials' => fn ($q) => $q->with('document')->withCount('downloads')]);

        if ($teacher !== null) {
            $query->where('teacher_id', $teacher->id);
        }

        return $query->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?Teacher $teacher, User $actor): Lesson
    {
        $session = $this->scope->currentSession();
        [$fields, $sectionIds] = $this->prepare($data, $teacher);

        $lesson = DB::transaction(function () use ($fields, $sectionIds, $session, $actor): Lesson {
            $lesson = Lesson::query()->create($fields + ['academic_session_id' => $session->id, 'created_by' => $actor->id]);
            $lesson->sections()->sync($sectionIds);

            return $lesson;
        });

        $this->logger->log('lessons', 'created', $lesson, "Created lesson #{$lesson->id}");

        return $this->find($lesson->id, $teacher);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Lesson $lesson, array $data, ?Teacher $teacher): Lesson
    {
        [$fields, $sectionIds] = $this->prepare($data, $teacher);

        DB::transaction(function () use ($lesson, $fields, $sectionIds): void {
            $lesson->fill($fields)->save();
            $lesson->sections()->sync($sectionIds);
        });

        $this->logger->log('lessons', 'updated', $lesson, "Updated lesson #{$lesson->id}");

        return $this->find($lesson->id, $teacher);
    }

    public function delete(Lesson $lesson): void
    {
        // There is no restore, so release the sections (they cannot be removed while linked).
        $lesson->sections()->detach();
        $lesson->delete();

        $this->logger->log('lessons', 'deleted', $lesson, "Deleted lesson #{$lesson->id}");
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function addMaterial(Lesson $lesson, array $data, ?UploadedFile $file, User $actor): LessonMaterial
    {
        $type = MaterialType::from((string) $data['type']);

        $material = DB::transaction(function () use ($lesson, $data, $type, $file, $actor): LessonMaterial {
            $material = LessonMaterial::query()->create([
                'lesson_id' => $lesson->id,
                'type' => $type,
                'title' => $data['title'],
                'url' => $type->isLink() ? $data['url'] : null,
                'body' => $data['body'] ?? null,
                'sort_order' => (int) $lesson->materials()->max('sort_order') + 1,
            ]);

            if ($file !== null && ! $type->isLink()) {
                $document = $this->documents->store($material, $file, 'lesson_material', (string) $data['title'], $actor);
                $material->update(['document_id' => $document->id]);
            }

            return $material;
        });

        $this->logger->log('lessons', 'material_added', $lesson, "Added material #{$material->id} to lesson #{$lesson->id}");

        return $material->load('document')->loadCount('downloads');
    }

    public function material(Lesson $lesson, int $materialId): LessonMaterial
    {
        return $lesson->materials()->with('document')->findOrFail($materialId);
    }

    public function deleteMaterial(LessonMaterial $material): void
    {
        $document = $material->document;
        $material->delete();

        if ($document !== null) {
            $this->documents->delete($document);
        }

        $this->logger->log('lessons', 'material_deleted', null, "Deleted lesson material #{$material->id}");
    }

    /**
     * Links and plain notes have no file to download.
     */
    public function download(LessonMaterial $material): StreamedResponse
    {
        $document = $material->document;
        abort_unless($document instanceof Document, 404);

        return $this->documents->download($document);
    }

    /**
     * Every student the lesson is for, with their completion time and number of downloads.
     *
     * @return list<array<string, mixed>>
     */
    public function progress(Lesson $lesson): array
    {
        $sectionIds = $lesson->sections()->pluck('sections.id')->all();
        $enrollments = StudentEnrollment::query()->with(['student', 'section.schoolClass', 'section.shift'])
            ->where('academic_session_id', $lesson->academic_session_id)->where('school_class_id', $lesson->school_class_id)
            ->where('status', EnrollmentStatus::Active->value)
            ->when($sectionIds !== [], fn ($q) => $q->whereIn('section_id', $sectionIds))
            ->orderBy('section_id')->orderBy('roll_no')->get();

        $completions = $lesson->completions()->get()->keyBy('student_id');
        $downloads = LessonDownload::query()->whereIn('lesson_material_id', $lesson->materials()->pluck('id'))
            ->whereNotNull('student_id')->get()->countBy('student_id');

        return array_values($enrollments->map(fn (StudentEnrollment $e): array => [
            'student_id' => $e->student_id,
            'name' => $e->student->name,
            'name_bn' => $e->student->name_bn,
            'roll_no' => $e->roll_no,
            'section' => SectionBrief::make($e->section),
            'completed_at' => $completions->get($e->student_id)?->completed_at->toIso8601String(),
            'downloads' => (int) $downloads->get($e->student_id, 0),
        ])->all());
    }

    // ───────────── Student / parent view ─────────────

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Lesson>
     */
    public function paginateFor(?StudentEnrollment $enrollment, int $studentId, array $filters, ?string $search, int $perPage): LengthAwarePaginator
    {
        $page = $this->searched(Lesson::query()->with(self::RELATIONS)->withCount('materials')->visibleTo($enrollment), $filters, $search)
            ->orderByRaw('COALESCE(publish_at, created_at) DESC')->orderByDesc('id')->paginate($perPage);

        $done = LessonCompletion::query()->where('student_id', $studentId)->whereIn('lesson_id', collect($page->items())->pluck('id'))->get()->keyBy('lesson_id');

        foreach ($page->items() as $lesson) {
            $lesson->setRelation('ownCompletion', $done->get($lesson->id));
        }

        return $page;
    }

    public function findFor(?StudentEnrollment $enrollment, int $studentId, int $id): Lesson
    {
        $lesson = Lesson::query()->with(self::RELATIONS)->with('materials.document')->withCount('materials')->visibleTo($enrollment)->findOrFail($id);
        $lesson->setRelation('ownCompletion', $lesson->completions()->where('student_id', $studentId)->first());

        return $lesson;
    }

    public function complete(Lesson $lesson, int $studentId): void
    {
        LessonCompletion::query()->firstOrCreate(['lesson_id' => $lesson->id, 'student_id' => $studentId], ['completed_at' => now()]);
    }

    public function uncomplete(Lesson $lesson, int $studentId): void
    {
        $lesson->completions()->where('student_id', $studentId)->delete();
    }

    public function recordDownload(LessonMaterial $material, int $studentId, User $user): void
    {
        LessonDownload::query()->create(['lesson_material_id' => $material->id, 'student_id' => $studentId, 'user_id' => $user->id, 'downloaded_at' => now()]);
    }

    /**
     * @param  Builder<Lesson>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<Lesson>
     */
    private function searched(Builder $query, array $filters, ?string $search): Builder
    {
        if (! empty($filters['subject_id'])) {
            $query->where('subject_id', (int) $filters['subject_id']);
        }

        return $query->when($search, fn (Builder $q, string $term) => $q->where(fn (Builder $inner) => $inner->where('title', 'like', "%$term%")->orWhere('description', 'like', "%$term%")));
    }

    /**
     * Validates the class/section/chapter combination and returns the columns plus the sections to attach.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: array<string, mixed>, 1: list<int>}
     */
    private function prepare(array $data, ?Teacher $teacher): array
    {
        $classId = (int) $data['school_class_id'];
        $subjectId = (int) $data['subject_id'];
        $sectionIds = array_values(array_unique(array_map(fn (mixed $id): int => (int) $id, (array) ($data['section_ids'] ?? []))));

        if ($sectionIds !== [] && Section::query()->whereIn('id', $sectionIds)->where('school_class_id', $classId)->count() !== count($sectionIds)) {
            throw new DomainException(__('learning.section_class_mismatch'), 'section_class_mismatch', 422);
        }

        if ($teacher !== null) {
            $own = $this->scope->assertTeaches($teacher, $classId, $subjectId);

            if (array_diff($sectionIds, $own) !== []) {
                throw $this->scope->notYours();
            }

            // A teacher never publishes to the whole class: no selection means all of their own sections.
            $sectionIds = $sectionIds === [] ? $own : $sectionIds;
        }

        [$chapterId, $topicId] = $this->chapterAndTopic($classId, $subjectId, $data['chapter_id'] ?? null, $data['topic_id'] ?? null);

        return [[
            'school_class_id' => $classId,
            'subject_id' => $subjectId,
            'teacher_id' => $teacher !== null ? $teacher->id : (int) $data['teacher_id'],
            'chapter_id' => $chapterId,
            'topic_id' => $topicId,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'status' => $data['status'],
            'publish_at' => empty($data['publish_at']) ? null : Carbon::parse((string) $data['publish_at'])->setTimezone((string) config('app.timezone')),
        ], $sectionIds];
    }

    /**
     * @return array{0: int|null, 1: int|null}
     */
    private function chapterAndTopic(int $classId, int $subjectId, mixed $chapterId, mixed $topicId): array
    {
        $topic = empty($topicId) ? null : Topic::query()->find((int) $topicId);

        if (! empty($topicId) && ($topic === null || (! empty($chapterId) && $topic->chapter_id !== (int) $chapterId))) {
            throw new DomainException(__('learning.topic_mismatch'), 'topic_mismatch', 422);
        }

        $chapterId = $topic !== null ? $topic->chapter_id : (empty($chapterId) ? null : (int) $chapterId);

        if ($chapterId !== null && ! Chapter::query()->whereKey($chapterId)->where('school_class_id', $classId)->where('subject_id', $subjectId)->exists()) {
            throw new DomainException(__('learning.chapter_mismatch'), 'chapter_mismatch', 422);
        }

        return [$chapterId, $topic?->id];
    }
}
