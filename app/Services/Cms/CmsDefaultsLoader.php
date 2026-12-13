<?php

namespace App\Services\Cms;

use App\Enums\CmsContentType;
use App\Enums\WebsiteSectionKey;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use JsonException;
use RuntimeException;

/**
 * Reads and validates the default pages and menus (config('cms.defaults_path')). A malformed file stops the
 * seeding with a message naming the file, so a bad edit never half-fills the CMS.
 */
class CmsDefaultsLoader
{
    private const KEY = '/^[A-Za-z0-9._-]{1,100}$/';

    /**
     * @return array{pages: list<array<string, mixed>>, menus: array{header: list<array<string, mixed>>, footer: list<array<string, mixed>>}}
     */
    public function load(): array
    {
        return ['pages' => $this->pages(), 'menus' => $this->menus()];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function pages(): array
    {
        $pages = [];

        foreach (File::glob($this->dir().'/pages/*.json') ?: [] as $file) {
            $page = $this->validatePage($file, $this->read($file));
            $pages[$page['slug']] = $page;
        }

        uasort($pages, fn (array $a, array $b): int => $a['sort_order'] <=> $b['sort_order']);

        return array_values($pages);
    }

    /**
     * @return array{header: list<array<string, mixed>>, footer: list<array<string, mixed>>}
     */
    public function menus(): array
    {
        $file = $this->dir().'/menus.json';

        if (! File::exists($file)) {
            return ['header' => [], 'footer' => []];
        }

        $data = $this->read($file);
        $menus = [
            'header' => $this->validateNodes($file, $data['header'] ?? [], 'header', 1),
            'footer' => $this->validateNodes($file, $data['footer'] ?? [], 'footer', 1),
        ];

        $keys = [...$this->menuKeys($menus['header']), ...$this->menuKeys($menus['footer'])];

        if (count($keys) !== count(array_unique($keys))) {
            throw new RuntimeException("CMS defaults file {$file}: menu keys must be unique.");
        }

        return $menus;
    }

    private function dir(): string
    {
        return rtrim((string) config('cms.defaults_path'), '/\\');
    }

    /**
     * @return array<string, mixed>
     */
    private function read(string $file): array
    {
        try {
            $data = json_decode(File::get($file), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException("CMS defaults file {$file} is not valid JSON: {$e->getMessage()}", 0, $e);
        }

        if (! is_array($data)) {
            throw new RuntimeException("CMS defaults file {$file} must hold a JSON object.");
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validatePage(string $file, array $data): array
    {
        $validator = Validator::make($data, [
            'slug' => ['required', 'string', Rule::in(array_keys(config('cms.pages')))],
            'path' => ['present', 'string'],
            'sort_order' => ['required', 'integer', 'between:0,65535'],
            'is_locked' => ['required', 'boolean'],
            'title' => ['required', 'string', 'max:200'],
            'title_bn' => ['nullable', 'string', 'max:200'],
            'meta_title' => ['nullable', 'string', 'max:160'],
            'meta_title_bn' => ['nullable', 'string', 'max:160'],
            'meta_description' => ['nullable', 'string', 'max:300'],
            'meta_description_bn' => ['nullable', 'string', 'max:300'],
            'default_banner' => ['nullable', 'string', 'max:100'],
            'legacy_section' => ['nullable', Rule::in(WebsiteSectionKey::values())],
            'contents' => ['present', 'array'],
            'contents.*.key' => ['required', 'string', 'regex:'.self::KEY],
            'contents.*.type' => ['required', Rule::in(CmsContentType::values())],
            'contents.*.group' => ['required', 'string', 'max:100'],
            'contents.*.label' => ['required', 'string', 'max:150'],
            'contents.*.value' => ['nullable', 'string', 'max:20000'],
            'contents.*.value_bn' => ['nullable', 'string', 'max:20000'],
            'contents.*.default_image' => ['nullable', 'string', 'max:100'],
            'contents.*.sort_order' => ['required', 'integer', 'between:0,65535'],
        ]);

        $errors = $validator->errors()->all();

        if ($errors === []) {
            $errors = $this->contentProblems($file, $data);
        }

        if (is_string($data['slug'] ?? null) && $data['slug'] !== basename($file, '.json')) {
            $errors[] = 'slug must equal the file name.';
        }

        if ($errors !== []) {
            throw new RuntimeException("CMS defaults file {$file} is invalid: ".implode(' ', $errors));
        }

        return $data;
    }

    /**
     * Rules the validator cannot express: unique keys, `_image` slots, the legacy pair.
     *
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    private function contentProblems(string $file, array $data): array
    {
        $errors = [];
        $keys = array_column($data['contents'], 'key');

        if (count($keys) !== count(array_unique($keys))) {
            $errors[] = 'content keys must be unique.';
        }

        foreach ($data['contents'] as $content) {
            $isImage = $content['type'] === CmsContentType::Image->value;

            if ($isImage && ! str_ends_with($content['key'], '_image')) {
                $errors[] = "image content {$content['key']} must end with _image.";
            }

            if ($isImage && (($content['value'] ?? null) !== null || ($content['value_bn'] ?? null) !== null)) {
                $errors[] = "image content {$content['key']} cannot hold text.";
            }
        }

        if (($data['legacy_section'] ?? null) !== null && array_diff(['body', 'body_image'], $keys) !== []) {
            $errors[] = 'a page with legacy_section needs the contents body and body_image.';
        }

        return $errors;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function validateNodes(string $file, mixed $nodes, string $location, int $depth): array
    {
        if (! is_array($nodes) || ($depth > 2 && $nodes !== [])) {
            throw new RuntimeException("CMS defaults file {$file}: {$location} menu must be a list, at most 2 levels deep.");
        }

        $valid = [];

        foreach ($nodes as $node) {
            $validator = Validator::make(is_array($node) ? $node : [], [
                'key' => ['required', 'string', 'max:120', 'regex:'.self::KEY],
                'label' => ['required', 'string', 'max:150'],
                'label_bn' => ['nullable', 'string', 'max:150'],
                'path' => ['nullable', 'string', 'max:120'],
                'page_slug' => ['nullable', Rule::in(array_keys(config('cms.pages')))],
                'sort_order' => ['required', 'integer', 'between:0,65535'],
                'children' => ['sometimes', 'array'],
            ]);

            if ($validator->fails()) {
                throw new RuntimeException("CMS defaults file {$file}: invalid {$location} menu item: ".implode(' ', $validator->errors()->all()));
            }

            $node['children'] = $this->validateNodes($file, $node['children'] ?? [], $location, $depth + 1);
            $valid[] = $node;
        }

        return $valid;
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     * @return list<string>
     */
    private function menuKeys(array $nodes): array
    {
        $keys = [];

        foreach ($nodes as $node) {
            $keys = [...$keys, $node['key'], ...$this->menuKeys($node['children'])];
        }

        return $keys;
    }
}
