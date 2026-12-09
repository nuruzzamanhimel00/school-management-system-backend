<?php

namespace Database\Seeders;

use App\Enums\SystemRole;
use App\Models\Role;
use App\Support\PermissionCatalog;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

/**
 * Idempotent: creates the eight system roles. Default grants are applied only when a role is first
 * created, so re-seeding never overwrites edits made on the permission matrix.
 */
class RoleSeeder extends Seeder
{
    public function run(): void
    {
        foreach (SystemRole::cases() as $systemRole) {
            $role = Role::query()->firstOrNew(['name' => $systemRole->value, 'guard_name' => 'web']);

            $role->fill([
                'is_system' => true,
                'label_en' => $systemRole->labelEn(),
                'label_bn' => $systemRole->labelBn(),
            ]);
            $role->save();

            if ($role->wasRecentlyCreated) {
                $role->syncPermissions((new PermissionCatalog)->expand(config('permissions.role_defaults.'.$systemRole->value, [])));
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
