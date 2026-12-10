<?php

namespace App\Services\Learning;

use App\Exceptions\DomainException;
use App\Models\Chapter;
use App\Models\Teacher;
use App\Models\Topic;
use App\Support\ActivityLogger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Chapters and topics of a class + subject (spec §7). They are shared by everyone who teaches that subject there.
 */
class ChapterService
{
    public function __construct(
        private readonly TeachingScope $scope,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @return Collection<int, Chapter>
     */
    public function list(?int $classId, ?int $subjectId, ?Teacher $teacher): Collection
    {
        if ($teacher !== null) {
            $this->scope->assertTeaches($teacher, (int) $classId, (int) $subjectId);
        }

        return Chapter::query()->with('topics')
            ->when($classId, fn ($q, int $id) => $q->where('school_class_id', $id))
            ->when($subjectId, fn ($q, int $id) => $q->where('subject_id', $id))
            ->orderBy('school_class_id')->orderBy('subject_id')->orderBy('sort_order')->orderBy('id')->get();
    }

    public function find(int $id, ?Teacher $teacher): Chapter
    {
        $chapter = Chapter::query()->with('topics')->findOrFail($id);

        if ($teacher !== null && ! $this->scope->teaches($teacher, $chapter->school_class_id, $chapter->subject_id)) {
            throw (new ModelNotFoundException)->setModel(Chapter::class, [$id]);
        }

        return $chapter;
    }

    public function findTopic(int $id, ?Teacher $teacher): Topic
    {
        $topic = Topic::query()->with('chapter')->findOrFail($id);

        if ($teacher !== null && ! $this->scope->teaches($teacher, $topic->chapter->school_class_id, $topic->chapter->subject_id)) {
            throw (new ModelNotFoundException)->setModel(Topic::class, [$id]);
        }

        return $topic;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?Teacher $teacher): Chapter
    {
        if ($teacher !== null) {
            $this->scope->assertTeaches($teacher, (int) $data['school_class_id'], (int) $data['subject_id']);
        }

        $chapter = Chapter::query()->create([
            'school_class_id' => (int) $data['school_class_id'],
            'subject_id' => (int) $data['subject_id'],
            'title' => $data['title'],
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ]);

        $this->logger->log('lessons', 'chapter_created', $chapter, "Created chapter #{$chapter->id}");

        return $chapter->load('topics');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Chapter $chapter, array $data): Chapter
    {
        $chapter->fill(['title' => $data['title'], 'sort_order' => (int) ($data['sort_order'] ?? $chapter->sort_order)])->save();

        $this->logger->log('lessons', 'chapter_updated', $chapter, "Updated chapter #{$chapter->id}");

        return $chapter->load('topics');
    }

    public function delete(Chapter $chapter): void
    {
        if ($chapter->lessons()->exists()) {
            throw new DomainException(__('messages.in_use', ['usage' => __('learning.usage_lessons')]), 'in_use');
        }

        $chapter->delete();

        $this->logger->log('lessons', 'chapter_deleted', $chapter, "Deleted chapter #{$chapter->id}");
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function addTopic(Chapter $chapter, array $data): Topic
    {
        $topic = $chapter->topics()->create(['title' => $data['title'], 'sort_order' => (int) ($data['sort_order'] ?? 0)]);

        $this->logger->log('lessons', 'topic_created', $topic, "Created topic #{$topic->id}");

        return $topic;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateTopic(Topic $topic, array $data): Topic
    {
        $topic->fill(['title' => $data['title'], 'sort_order' => (int) ($data['sort_order'] ?? $topic->sort_order)])->save();

        $this->logger->log('lessons', 'topic_updated', $topic, "Updated topic #{$topic->id}");

        return $topic;
    }

    /**
     * Lessons that used the topic keep their chapter.
     */
    public function deleteTopic(Topic $topic): void
    {
        $topic->delete();

        $this->logger->log('lessons', 'topic_deleted', $topic, "Deleted topic #{$topic->id}");
    }
}
