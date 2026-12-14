<?php

namespace App\Services\Cms;

use App\Enums\CmsContentType;
use App\Models\CmsPage;
use App\Models\CmsPageContent;
use App\Support\ActivityLogger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Admin side of the fixed pages: read them and save the edits. Pages are never created or deleted here.
 */
class CmsPageService
{
    private const PAGE_FIELDS = ['title', 'title_bn', 'meta_title', 'meta_title_bn', 'meta_description', 'meta_description_bn', 'is_active'];

    public function __construct(private readonly ActivityLogger $logger) {}

    /**
     * @return Collection<int, CmsPage>
     */
    public function list(): Collection
    {
        return CmsPage::query()->withCount('contents')->orderBy('sort_order')->orderBy('id')->get();
    }

    public function find(string $slug): CmsPage
    {
        return CmsPage::query()->with(['media', 'contents.media'])->where('slug', $slug)->firstOrFail();
    }

    /**
     * Keys and fields that were not sent stay as they are. Validation already proved that every content key
     * belongs to the page and that pictures are only sent for picture slots.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(CmsPage $page, array $data): CmsPage
    {
        DB::transaction(function () use ($page, $data): void {
            $page->fill(array_intersect_key($data, array_flip(self::PAGE_FIELDS)))->save();
            $this->saveImage($page, $data['banner'] ?? null, $data['remove_banner'] ?? false);

            $contents = $page->contents->keyBy('key');

            foreach ($data['contents'] ?? [] as $item) {
                $content = $contents->get($item['key']);

                if ($content->type === CmsContentType::Image) {
                    $this->saveImage($content, $item['image'] ?? null, $item['remove_image'] ?? false);

                    if (array_key_exists('value', $item) || array_key_exists('value_bn', $item)) {
                        $content->fill(array_intersect_key($item, array_flip(['value', 'value_bn'])))->save();
                    }

                    continue;
                }

                $content->fill(array_intersect_key($item, array_flip(['value', 'value_bn'])))->save();
            }

            // Content edits alone do not change the page row; keep "updated at" honest.
            $page->touch();
        });

        $this->logger->log('cms', 'page_updated', $page, "Updated CMS page {$page->slug}");

        return $this->find($page->slug);
    }

    private function saveImage(CmsPage|CmsPageContent $model, mixed $upload, mixed $remove): void
    {
        if ($upload !== null) {
            $model->attachImage($upload);
        } elseif (filter_var($remove, FILTER_VALIDATE_BOOLEAN)) {
            $model->removeImage();
        }
    }
}
