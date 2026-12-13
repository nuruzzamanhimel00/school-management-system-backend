<?php

namespace App\Services\PublicSite;

use App\Enums\EmploymentStatus;
use App\Models\Document;
use App\Models\NewsPost;
use App\Models\Notice;
use App\Models\SchoolClass;
use App\Models\SchoolEvent;
use App\Models\Shift;
use App\Models\Teacher;
use App\Models\WebsiteSection;
use App\Support\InstitutionBranding;
use App\Support\SettingsRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Read side of the public website: only published, public rows ever leave through here.
 */
class PublicContentService
{
    private const INSTITUTION = ['name', 'name_bn', 'short_name', 'eiin', 'address', 'phone', 'email'];

    private const SEO = ['meta_title', 'meta_description', 'meta_keywords'];

    public function __construct(private readonly SettingsRepository $settings, private readonly InstitutionBranding $branding) {}

    /**
     * The institution details; `logo_url` / `favicon_url` are null while the default picture is used.
     *
     * @return array<string, string|null>
     */
    public function institution(): array
    {
        return [...$this->settingValues('institution', self::INSTITUTION), ...$this->branding->urls()];
    }

    /**
     * @return array<string, string>
     */
    public function seo(): array
    {
        return $this->settingValues('seo', self::SEO);
    }

    /**
     * @return Collection<int, WebsiteSection>
     */
    public function sections(): Collection
    {
        return WebsiteSection::query()->with('media')->where('is_active', true)->orderBy('sort_order')->get();
    }

    /**
     * @return Collection<int, Teacher>
     */
    public function teachers(): Collection
    {
        return Teacher::query()->with(['media', 'user', 'department'])
            ->where('employment_status', EmploymentStatus::Active->value)
            ->orderBy('joining_date')->orderBy('id')
            ->get();
    }

    /**
     * @return Collection<int, SchoolClass>
     */
    public function classes(): Collection
    {
        return SchoolClass::query()->where('is_active', true)
            ->with(['groups', 'classSubjects' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')->orderBy('id'), 'classSubjects.subject'])
            ->orderBy('sort_order')->orderBy('level')
            ->get();
    }

    /**
     * @return Collection<int, Shift>
     */
    public function shifts(): Collection
    {
        return Shift::query()->where('is_active', true)->orderBy('start_time')->get();
    }

    /**
     * @return LengthAwarePaginator<int, Notice>
     */
    public function notices(?string $search, int $perPage): LengthAwarePaginator
    {
        return $this->publicNotices()
            ->when($search, fn (Builder $q, string $term) => $q->where(fn (Builder $inner) => $inner
                ->where('title', 'like', "%$term%")->orWhere('title_bn', 'like', "%$term%")))
            ->orderByDesc('published_at')->orderByDesc('id')
            ->paginate($perPage);
    }

    public function notice(int $id): Notice
    {
        return $this->publicNotices()->with('documents')->findOrFail($id);
    }

    public function noticeDocument(int $noticeId, int $documentId): Document
    {
        return $this->publicNotices()->findOrFail($noticeId)->documents()->findOrFail($documentId);
    }

    /**
     * @return LengthAwarePaginator<int, NewsPost>
     */
    public function news(int $perPage): LengthAwarePaginator
    {
        return NewsPost::query()->with('media')->visible()->orderByDesc('published_at')->orderByDesc('id')->paginate($perPage);
    }

    public function newsBySlug(string $slug): NewsPost
    {
        return NewsPost::query()->visible()->where('slug', $slug)->firstOrFail();
    }

    /**
     * @return LengthAwarePaginator<int, SchoolEvent>
     */
    public function events(string $when, int $perPage): LengthAwarePaginator
    {
        $query = $this->publicEvents()->with('media');

        return ($when === 'past'
            ? $query->past()->orderByDesc('start_at')->orderByDesc('id')
            : $query->upcoming()->orderBy('start_at')->orderBy('id'))->paginate($perPage);
    }

    public function event(int $id): SchoolEvent
    {
        return $this->publicEvents()->findOrFail($id);
    }

    /**
     * @return Builder<Notice>
     */
    private function publicNotices(): Builder
    {
        return Notice::query()->visible()->where('is_public', true);
    }

    /**
     * @return Builder<SchoolEvent>
     */
    private function publicEvents(): Builder
    {
        return SchoolEvent::query()->where('is_public', true)->where('is_published', true);
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, string>
     */
    private function settingValues(string $group, array $keys): array
    {
        $values = [];

        foreach ($keys as $key) {
            $values[$key] = (string) $this->settings->get($group, $key);
        }

        return $values;
    }
}
