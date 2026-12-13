<?php

namespace App\Services\Cms;

use App\Enums\CmsMenuLocation;
use App\Models\CmsMenuItem;
use App\Support\ActivityLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The fixed header and footer menus. Admins rename, hide and reorder items; the structure and paths stay.
 */
class CmsMenuService
{
    public function __construct(private readonly ActivityLogger $logger) {}

    /**
     * Admin view: every item, hidden ones included, as a two-level tree.
     *
     * @return list<array<string, mixed>>
     */
    public function tree(CmsMenuLocation $location): array
    {
        $items = $this->items($location);

        return $this->build($items, null, fn (CmsMenuItem $item): array => [
            'id' => $item->id,
            'key' => $item->key,
            'parent_id' => $item->parent_id,
            'label' => $item->label,
            'label_bn' => $item->label_bn,
            'path' => $item->path,
            'page_slug' => $item->page_slug,
            'is_active' => $item->is_active,
            'sort_order' => $item->sort_order,
        ]);
    }

    /**
     * Public view: only active items, without the ones whose page is hidden. A heading left without links goes too.
     *
     * @param  array<int, string>  $hiddenPages  slugs of the hidden pages
     * @return list<array<string, mixed>>
     */
    public function publicTree(CmsMenuLocation $location, array $hiddenPages): array
    {
        $items = $this->items($location)->filter(
            fn (CmsMenuItem $item): bool => $item->is_active && ! in_array($item->page_slug, $hiddenPages, true),
        );

        $tree = $this->build($items, null, fn (CmsMenuItem $item): array => [
            'key' => $item->key,
            'label' => $item->label,
            'label_bn' => $item->label_bn,
            'path' => $item->path,
        ]);

        return array_values(array_filter($tree, fn (array $node): bool => $node['path'] !== null || $node['children'] !== []));
    }

    /**
     * Saves the label, visibility and order of the sent items (ids were validated against the location).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public function update(CmsMenuLocation $location, array $rows): array
    {
        DB::transaction(function () use ($rows): void {
            foreach ($rows as $row) {
                // Only the fields that were sent change.
                CmsMenuItem::query()->whereKey($row['id'])->update(
                    array_intersect_key($row, array_flip(['label', 'label_bn', 'is_active', 'sort_order'])),
                );
            }
        });

        $this->logger->log('cms', 'menu_updated', null, "Updated the {$location->value} menu", ['items' => count($rows)]);

        return $this->tree($location);
    }

    /**
     * @return Collection<int, CmsMenuItem>
     */
    private function items(CmsMenuLocation $location): Collection
    {
        return CmsMenuItem::query()->where('location', $location->value)->orderBy('sort_order')->orderBy('id')->get();
    }

    /**
     * @param  Collection<int, CmsMenuItem>  $items
     * @param  callable(CmsMenuItem): array<string, mixed>  $shape
     * @return list<array<string, mixed>>
     */
    private function build(Collection $items, ?int $parentId, callable $shape): array
    {
        $nodes = [];

        foreach ($items->where('parent_id', $parentId) as $item) {
            $nodes[] = $shape($item) + ['children' => $this->build($items, $item->id, $shape)];
        }

        return $nodes;
    }
}
