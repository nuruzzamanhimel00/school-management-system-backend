<?php

namespace App\Services\Notices;

use App\Enums\EnrollmentStatus;
use App\Enums\NoticeAudience;
use App\Exceptions\DomainException;
use App\Models\AcademicSession;
use App\Models\ClassTeacherAssignment;
use App\Models\Guardian;
use App\Models\Notice;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Teacher;
use App\Models\TeacherSubjectAssignment;
use App\Models\User;
use App\Services\Mail\EmailService;
use App\Support\ActivityLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Notices (spec §14): audience targeting, scheduling, attachments (via documents), publish/unpublish and
 * the notice e-mail. Panels read through the `visibleTo*` queries so each role only sees its own notices.
 */
class NoticeService
{
    private const FIELDS = [
        'title', 'title_bn', 'body', 'body_bn', 'type', 'audience', 'school_class_id', 'section_id', 'is_public', 'send_email',
        'publish_at', 'expires_at',
    ];

    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly EmailService $emails,
        private readonly RecipientResolver $recipients,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Notice>
     */
    public function paginate(array $filters, ?string $search, int $perPage): LengthAwarePaginator
    {
        $query = Notice::query()->with(['schoolClass', 'section.schoolClass', 'documents'])
            ->when($search, fn (Builder $q, string $term) => $q->where(fn (Builder $inner) => $inner->where('title', 'like', "%$term%")->orWhere('title_bn', 'like', "%$term%")->orWhere('body', 'like', "%$term%")));

        foreach (['type', 'audience'] as $column) {
            if (! empty($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }

        match ($filters['state'] ?? null) {
            'draft' => $query->where('is_published', false)->whereNull('publish_at'),
            'scheduled' => $query->where('is_published', false)->whereNotNull('publish_at'),
            'published' => $query->where('is_published', true)->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now())),
            'expired' => $query->where('is_published', true)->where('expires_at', '<=', now()),
            default => null,
        };

        return $query->latest('id')->paginate($perPage);
    }

    public function find(int $id): Notice
    {
        return Notice::query()->with(['schoolClass', 'section.schoolClass', 'documents'])->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data  notice fields plus `publish` (publish immediately)
     */
    public function create(array $data, User $actor): Notice
    {
        $notice = DB::transaction(function () use ($data, $actor): Notice {
            $notice = Notice::query()->create($this->fields($data) + ['created_by' => $actor->id]);

            if (! empty($data['publish']) && ($notice->publish_at === null || $notice->publish_at->isPast())) {
                $this->publish($notice, false);
            }

            return $notice;
        });

        $this->logger->log('communication', 'notice_created', $notice, "Created notice #{$notice->id}");

        return $this->find($notice->id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Notice $notice, array $data): Notice
    {
        $notice->fill($this->fields($data))->save();

        $this->logger->log('communication', 'notice_updated', $notice, "Updated notice #{$notice->id}", ['fields' => array_keys($data)]);

        return $this->find($notice->id);
    }

    public function delete(Notice $notice): void
    {
        $notice->delete();

        $this->logger->log('communication', 'notice_deleted', $notice, "Deleted notice #{$notice->id}");
    }

    /**
     * Make the notice visible now and send its e-mail once (if requested).
     */
    public function publish(Notice $notice, bool $log = true): Notice
    {
        if (! $notice->is_published) {
            $notice->forceFill(['is_published' => true, 'published_at' => now()])->save();
        }

        $this->queueEmails($notice);

        if ($log) {
            $this->logger->log('communication', 'notice_published', $notice, "Published notice #{$notice->id}");
        }

        return $this->find($notice->id);
    }

    public function unpublish(Notice $notice): Notice
    {
        $notice->forceFill(['is_published' => false, 'published_at' => null, 'publish_at' => null])->save();

        $this->logger->log('communication', 'notice_unpublished', $notice, "Unpublished notice #{$notice->id}");

        return $this->find($notice->id);
    }

    /**
     * Publishes every scheduled notice whose time has come. Run every minute by the scheduler.
     */
    public function publishDue(): int
    {
        $due = Notice::query()->where('is_published', false)->whereNotNull('publish_at')->where('publish_at', '<=', now())->get();

        foreach ($due as $notice) {
            $this->publish($notice);
        }

        return $due->count();
    }

    /**
     * Queue the e-mail to the audience, once per notice.
     */
    public function queueEmails(Notice $notice): int
    {
        if (! $notice->send_email || $notice->email_queued_at !== null) {
            return 0;
        }

        $recipients = $this->audience($notice);

        DB::transaction(function () use ($notice, $recipients): void {
            foreach ($recipients as $recipient) {
                $this->emails->queue(
                    'notice', $recipient['email'], $recipient['name'], $recipient['locale'],
                    ['notice_id' => $notice->id, 'title' => $notice->title, 'title_bn' => $notice->title_bn],
                    $notice, $recipient['user_id'],
                );
            }

            $notice->forceFill(['email_queued_at' => now()])->save();
        });

        return count($recipients);
    }

    /**
     * @return list<array{email: string, name: string, locale: string, user_id: int|null}>
     */
    public function audience(Notice $notice): array
    {
        $classId = $notice->school_class_id;
        $sectionId = $notice->section_id;

        return match ($notice->audience) {
            NoticeAudience::All => $this->recipients->merge($this->recipients->teachers(), $this->recipients->guardians(), $this->recipients->students()),
            NoticeAudience::Students => $this->recipients->students(),
            NoticeAudience::Teachers => $this->recipients->teachers(),
            NoticeAudience::Guardians => $this->recipients->guardians(),
            NoticeAudience::ByClass, NoticeAudience::BySection => $this->recipients->merge(
                $this->recipients->guardians($classId, $sectionId), $this->recipients->students($classId, $sectionId),
            ),
        };
    }

    /**
     * Notices a teacher may read: all/teacher notices plus class/section notices of the classes they teach.
     *
     * @return Builder<Notice>
     */
    public function visibleToTeacher(Teacher $teacher): Builder
    {
        $session = AcademicSession::current();
        $sectionIds = [];

        if ($session !== null) {
            $sectionIds = array_values(ClassTeacherAssignment::query()->where('academic_session_id', $session->id)->where('teacher_id', $teacher->id)->pluck('section_id')
                ->merge(TeacherSubjectAssignment::query()->where('academic_session_id', $session->id)->where('teacher_id', $teacher->id)->pluck('section_id'))
                ->map(fn (mixed $id): int => (int) $id)->unique()->all());
        }

        return $this->visible(['teachers'], $sectionIds);
    }

    /**
     * @return Builder<Notice>
     */
    public function visibleToGuardian(Guardian $guardian): Builder
    {
        return $this->visible(['guardians'], $this->sectionIdsOf(array_values($guardian->students()->pluck('students.id')->map(fn (mixed $id): int => (int) $id)->all())));
    }

    /**
     * @return Builder<Notice>
     */
    public function visibleToStudent(Student $student): Builder
    {
        return $this->visible(['students'], $this->sectionIdsOf([$student->id]));
    }

    /**
     * @param  list<string>  $audiences  role audiences besides "all"
     * @param  list<int>  $sectionIds  the viewer's sections (class notices match through them)
     * @return Builder<Notice>
     */
    private function visible(array $audiences, array $sectionIds): Builder
    {
        $classIds = $sectionIds === [] ? [] : Section::query()->whereIn('id', $sectionIds)->pluck('school_class_id')->unique()->all();

        return Notice::query()->visible()->with(['documents'])
            ->where(function (Builder $q) use ($audiences, $sectionIds, $classIds): void {
                $q->whereIn('audience', ['all', ...$audiences])
                    ->orWhere(fn (Builder $c) => $c->where('audience', 'class')->whereIn('school_class_id', $classIds))
                    ->orWhere(fn (Builder $s) => $s->where('audience', 'section')->whereIn('section_id', $sectionIds));
            })
            ->orderByDesc('published_at')->orderByDesc('id');
    }

    /**
     * @param  list<int>  $studentIds
     * @return list<int>
     */
    private function sectionIdsOf(array $studentIds): array
    {
        $session = AcademicSession::current();

        if ($session === null || $studentIds === []) {
            return [];
        }

        return array_values(StudentEnrollment::query()->where('academic_session_id', $session->id)->whereIn('student_id', $studentIds)
            ->where('status', EnrollmentStatus::Active->value)->pluck('section_id')->map(fn (mixed $id): int => (int) $id)->unique()->all());
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function fields(array $data): array
    {
        $fields = array_intersect_key($data, array_flip(self::FIELDS));
        $audience = NoticeAudience::tryFrom((string) ($fields['audience'] ?? 'all')) ?? NoticeAudience::All;

        if ($audience === NoticeAudience::BySection) {
            $section = Section::query()->find((int) ($fields['section_id'] ?? 0));

            if ($section === null) {
                throw new DomainException(__('messages.notice_target_missing'), 'notice_target_missing', 422);
            }

            $fields['school_class_id'] = $section->school_class_id;
        } elseif ($audience === NoticeAudience::ByClass) {
            if (empty($fields['school_class_id'])) {
                throw new DomainException(__('messages.notice_target_missing'), 'notice_target_missing', 422);
            }

            $fields['section_id'] = null;
        } else {
            $fields['school_class_id'] = null;
            $fields['section_id'] = null;
        }

        return $fields;
    }
}
