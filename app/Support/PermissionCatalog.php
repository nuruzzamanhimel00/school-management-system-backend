<?php

namespace App\Support;

/**
 * Reads config/permissions.php: the single source of truth for permission names.
 */
class PermissionCatalog
{
    /**
     * Flat list of every permission in the catalog.
     *
     * @return list<array{name: string, module: string, submodule: string, action: string, label_en: string, label_bn: string}>
     */
    public function all(): array
    {
        $labels = config('permissions.action_labels', []);
        $rows = [];

        foreach (config('permissions') as $module => $moduleDef) {
            if (! is_array($moduleDef) || ! isset($moduleDef['submodules'])) {
                continue;
            }

            foreach ($moduleDef['submodules'] as $submodule => $subDef) {
                foreach ($subDef['actions'] as $action) {
                    $rows[] = [
                        'name' => "$module.$submodule.$action",
                        'module' => $module,
                        'submodule' => $submodule,
                        'action' => $action,
                        'label_en' => $subDef['label_en'].' — '.($labels[$action]['en'] ?? ucfirst($action)),
                        'label_bn' => $subDef['label_bn'].' — '.($labels[$action]['bn'] ?? $action),
                    ];
                }
            }
        }

        return $rows;
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_column($this->all(), 'name');
    }

    /**
     * Expands names and fnmatch patterns (`academic.*`, `teachers.*.read`) into concrete permission names.
     *
     * @param  list<string>  $patterns
     * @return list<string>
     */
    public function expand(array $patterns): array
    {
        $names = $this->names();
        $expanded = [];

        foreach ($patterns as $pattern) {
            foreach ($names as $name) {
                if ($name === $pattern || fnmatch($pattern, $name)) {
                    $expanded[$name] = true;
                }
            }
        }

        return array_keys($expanded);
    }

    /**
     * Nested structure for the role matrix: module → submodule → actions.
     *
     * @return list<array<string, mixed>>
     */
    public function tree(): array
    {
        $labels = config('permissions.action_labels', []);
        $tree = [];

        foreach (config('permissions') as $module => $moduleDef) {
            if (! is_array($moduleDef) || ! isset($moduleDef['submodules'])) {
                continue;
            }

            $submodules = [];

            foreach ($moduleDef['submodules'] as $submodule => $subDef) {
                $submodules[] = [
                    'key' => $submodule,
                    'label_en' => $subDef['label_en'],
                    'label_bn' => $subDef['label_bn'],
                    'actions' => array_map(fn (string $action): array => [
                        'action' => $action,
                        'name' => "$module.$submodule.$action",
                        'label_en' => $labels[$action]['en'] ?? ucfirst($action),
                        'label_bn' => $labels[$action]['bn'] ?? $action,
                    ], $subDef['actions']),
                ];
            }

            $tree[] = [
                'key' => $module,
                'label_en' => $moduleDef['label_en'],
                'label_bn' => $moduleDef['label_bn'],
                'submodules' => $submodules,
            ];
        }

        return $tree;
    }
}
