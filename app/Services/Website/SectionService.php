<?php

namespace App\Services\Website;

use App\Enums\WebsiteSectionKey;
use App\Models\WebsiteSection;
use App\Support\ActivityLogger;
use Illuminate\Http\UploadedFile;

/**
 * The fixed text blocks of the website. A key that was never saved reads as an empty, inactive section.
 */
class SectionService
{
    private const FIELDS = ['title', 'title_bn', 'content', 'content_bn', 'meta_title', 'meta_description', 'is_active'];

    public function __construct(
        private readonly PublicImages $images,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * Every key, in the order of the enum.
     *
     * @return list<WebsiteSection>
     */
    public function all(): array
    {
        $stored = WebsiteSection::query()->get()->keyBy('key');

        return array_map(fn (string $key): WebsiteSection => $stored->get($key) ?? $this->blank($key), WebsiteSectionKey::values());
    }

    public function find(string $key): WebsiteSection
    {
        return WebsiteSection::query()->where('key', $key)->first() ?? $this->blank($key);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function save(string $key, array $data, ?UploadedFile $image): WebsiteSection
    {
        $section = $this->find($key);
        $old = $section->image_path;

        $section->fill(array_intersect_key($data, array_flip(self::FIELDS)));
        $section->sort_order = (int) array_search($key, WebsiteSectionKey::values(), true);

        if (! $section->exists && ! array_key_exists('is_active', $data)) {
            $section->is_active = true;
        }

        if ($image !== null) {
            $section->image_path = $this->images->store($image, 'website');
        } elseif (filter_var($data['remove_image'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $section->image_path = null;
        }

        $section->save();

        if ($old !== $section->image_path) {
            $this->images->delete($old);
        }

        $this->logger->log('website', 'section_saved', $section, "Saved website section {$key}");

        return $section->refresh();
    }

    private function blank(string $key): WebsiteSection
    {
        return new WebsiteSection(['key' => $key, 'title' => '', 'content' => '', 'is_active' => false]);
    }
}
