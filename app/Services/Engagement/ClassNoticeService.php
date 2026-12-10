<?php

namespace App\Services\Engagement;

use App\Enums\NoticeAudience;
use App\Enums\NoticeType;
use App\Exceptions\DomainException;
use App\Models\Notice;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Notices\NoticeService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * A teacher's notices to one of their own sections (spec §3 "Class-wise Notice"): published at once, no e-mail.
 */
class ClassNoticeService
{
    public function __construct(
        private readonly NoticeService $notices,
        private readonly TeacherStudentLinks $links,
    ) {}

    /**
     * @return LengthAwarePaginator<int, Notice>
     */
    public function paginate(User $author, int $perPage): LengthAwarePaginator
    {
        return $this->own($author)->latest('id')->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $data  section_id, title, title_bn, body, body_bn
     */
    public function create(Teacher $teacher, User $author, array $data): Notice
    {
        if (! in_array((int) $data['section_id'], $this->links->sectionIds($teacher), true)) {
            throw new DomainException(__('engagement.not_your_section'), 'not_your_section', 403);
        }

        return $this->notices->create([
            'title' => $data['title'],
            'title_bn' => $data['title_bn'] ?? null,
            'body' => $data['body'],
            'body_bn' => $data['body_bn'] ?? null,
            'type' => NoticeType::General->value,
            'audience' => NoticeAudience::BySection->value,
            'section_id' => (int) $data['section_id'],
            'is_public' => false,
            'send_email' => false,
            'publish' => true,
        ], $author);
    }

    public function delete(User $author, int $id): void
    {
        $this->notices->delete($this->own($author)->findOrFail($id));
    }

    /**
     * @return Builder<Notice>
     */
    private function own(User $author): Builder
    {
        return Notice::query()->with(['schoolClass', 'section.schoolClass', 'documents'])
            ->where('created_by', $author->id)->where('audience', NoticeAudience::BySection->value);
    }
}
