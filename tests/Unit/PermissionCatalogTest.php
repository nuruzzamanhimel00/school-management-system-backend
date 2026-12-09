<?php

use App\Support\PermissionCatalog;

it('builds unique module.submodule.action names with bilingual labels', function () {
    $all = (new PermissionCatalog)->all();
    $names = array_column($all, 'name');

    expect($names)->toBe(array_values(array_unique($names)));

    foreach ($all as $row) {
        expect($row['name'])->toBe("{$row['module']}.{$row['submodule']}.{$row['action']}")
            ->and($row['label_en'])->not->toBe('')
            ->and($row['label_bn'])->not->toBe('');
    }
});

it('only grants default permissions that exist in the catalog', function () {
    $names = (new PermissionCatalog)->names();

    foreach (config('permissions.role_defaults') as $role => $permissions) {
        expect(array_diff($permissions, $names))->toBe([], "role $role");
    }
});
