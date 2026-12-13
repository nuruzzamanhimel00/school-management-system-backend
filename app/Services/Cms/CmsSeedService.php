<?php

namespace App\Services\Cms;

use App\Models\CmsMenuItem;
use App\Models\CmsPage;
use App\Models\CmsPageContent;
use App\Models\WebsiteSection;
use Illuminate\Support\Facades\DB;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileCannotBeAdded;

/**
 * Fills the CMS tables from the default files. Idempotent: a page, content or menu item that exists is never
 * touched, so edits made in the panel survive every re-run. Used by CmsDefaultsSeeder and CmsResetService.
 */
class CmsSeedService
{
    public function __construct(private readonly CmsDefaultsLoader $loader) {}

    /**
     * @param  bool  $importLegacy  copy the old website sections into the new pages (first seeding only)
     */
    public function seed(bool $importLegacy): void
    {
        $this->seedFrom($this->loader->load(), $importLegacy);
    }

    /**
     * @param  array{pages: list<array<string, mixed>>, menus: array<string, list<array<string, mixed>>>}  $defaults
     */
    public function seedFrom(array $defaults, bool $importLegacy): void
    {
        DB::transaction(function () use ($defaults, $importLegacy): void {
            foreach ($defaults['pages'] as $data) {
                $this->seedPage($data, $importLegacy);
            }

            foreach ($defaults['menus'] as $location => $nodes) {
                $this->seedMenu($location, $nodes, null);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function seedPage(array $data, bool $importLegacy): void
    {
        $page = CmsPage::query()->firstOrCreate(['slug' => $data['slug']], [
            'path' => $data['path'],
            'sort_order' => $data['sort_order'],
            'is_locked' => $data['is_locked'],
            'is_active' => true,
            'title' => $data['title'],
            'title_bn' => $data['title_bn'] ?? null,
            'meta_title' => $data['meta_title'] ?? null,
            'meta_title_bn' => $data['meta_title_bn'] ?? null,
            'meta_description' => $data['meta_description'] ?? null,
            'meta_description_bn' => $data['meta_description_bn'] ?? null,
            'default_banner' => $data['default_banner'] ?? null,
        ]);

        foreach ($data['contents'] as $content) {
            CmsPageContent::query()->firstOrCreate(['cms_page_id' => $page->id, 'key' => $content['key']], [
                'type' => $content['type'],
                'group' => $content['group'],
                'label' => $content['label'],
                'value' => $content['value'] ?? null,
                'value_bn' => $content['value_bn'] ?? null,
                'default_image' => $content['default_image'] ?? null,
                'sort_order' => $content['sort_order'],
            ]);
        }

        // Only a page created by this run may take over the old section; later runs must not overwrite edits.
        if ($importLegacy && $page->wasRecentlyCreated && ($data['legacy_section'] ?? null) !== null) {
            $this->importLegacySection($page, $data['legacy_section']);
        }
    }

    private function importLegacySection(CmsPage $page, string $sectionKey): void
    {
        $section = WebsiteSection::query()->with('media')->where('key', $sectionKey)->first();

        if ($section === null) {
            return;
        }

        $page->fill(array_filter([
            'title' => $section->title,
            'title_bn' => $section->title_bn,
            'meta_title' => $section->meta_title,
            'meta_description' => $section->meta_description,
        ], fn (?string $value): bool => filled($value)))->save();

        $body = $page->contents()->where('key', 'body')->first();
        $body?->update(['value' => $section->content, 'value_bn' => $section->content_bn]);

        $bodyImage = $page->contents()->where('key', 'body_image')->first();
        $picture = $section->image();

        if ($bodyImage !== null && $picture !== null) {
            try {
                $picture->copy($bodyImage, $bodyImage->imageCollection());
            } catch (FileCannotBeAdded) {
                // The old file is gone; the page simply keeps its default picture.
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     */
    private function seedMenu(string $location, array $nodes, ?CmsMenuItem $parent): void
    {
        foreach ($nodes as $node) {
            $item = CmsMenuItem::query()->firstOrCreate(['key' => $node['key']], [
                'location' => $location,
                'parent_id' => $parent?->id,
                'label' => $node['label'],
                'label_bn' => $node['label_bn'] ?? null,
                'path' => $node['path'] ?? null,
                'page_slug' => $node['page_slug'] ?? null,
                'is_active' => true,
                'sort_order' => $node['sort_order'],
            ]);

            $this->seedMenu($location, $node['children'] ?? [], $item);
        }
    }
}
