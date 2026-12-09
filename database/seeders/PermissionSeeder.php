<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Support\PermissionCatalog;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

/**
 * Idempotent: syncs config/permissions.php into the permissions table.
 */
class PermissionSeeder extends Seeder
{
    public function run(PermissionCatalog $catalog): void
    {
        foreach ($catalog->all() as $row) {
            Permission::query()->updateOrCreate(
                ['name' => $row['name'], 'guard_name' => 'web'],
                [
                    'module' => $row['module'],
                    'submodule' => $row['submodule'],
                    'action' => $row['action'],
                    'label_en' => $row['label_en'],
                    'label_bn' => $row['label_bn'],
                ],
            );
        }

        Permission::query()->whereNotIn('name', $catalog->names())->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
