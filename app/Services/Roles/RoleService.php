<?php

namespace App\Services\Roles;

use App\Enums\SystemRole;
use App\Exceptions\DomainException;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

/**
 * Role CRUD and permission matrix changes (spec §20).
 */
class RoleService
{
    public function __construct(private readonly ActivityLogger $logger) {}

    /**
     * @return Collection<int, Role>
     */
    public function all(): Collection
    {
        return Role::query()->withCount(['users', 'permissions'])->orderByDesc('is_system')->orderBy('id')->get();
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $permissions
     */
    public function create(array $data, array $permissions, User $actor): Role
    {
        $this->guardGrantable($permissions, $actor);

        $role = DB::transaction(function () use ($data, $permissions): Role {
            $role = Role::query()->create([
                'name' => $this->uniqueName((string) $data['label_en']),
                'guard_name' => 'web',
                'is_system' => false,
                'label_en' => (string) $data['label_en'],
                'label_bn' => $data['label_bn'] ?? null,
                'description' => $data['description'] ?? null,
            ]);

            $role->syncPermissions($permissions);

            return $role;
        });

        $this->logger->log('roles', 'created', $role, "Created role {$role->name}", ['permissions' => $permissions]);

        return $role->loadCount(['users', 'permissions']);
    }

    /**
     * Update labels/description. The machine name never changes.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Role $role, array $data): Role
    {
        $role->fill($data)->save();

        $this->logger->log('roles', 'updated', $role, "Updated role {$role->name}", ['fields' => array_keys($data)]);

        return $role->loadCount(['users', 'permissions']);
    }

    public function delete(Role $role): void
    {
        if ($role->is_system) {
            throw new DomainException(__('messages.system_role_locked'), 'system_role_locked');
        }

        if ($role->users()->exists()) {
            throw new DomainException(__('messages.role_in_use'), 'role_in_use');
        }

        $role->delete();

        $this->logger->log('roles', 'deleted', null, "Deleted role {$role->name}");
    }

    /**
     * Replace the role's permissions with the given names.
     *
     * @param  list<string>  $permissions
     */
    public function syncPermissions(Role $role, array $permissions, User $actor): Role
    {
        if ($role->name === SystemRole::SuperAdmin->value) {
            throw new DomainException(__('messages.super_admin_permissions_locked'), 'super_admin_permissions_locked');
        }

        $this->guardGrantable($permissions, $actor, $role);

        $before = $role->permissions()->pluck('name')->sort()->values()->all();

        $role->syncPermissions(Permission::query()->whereIn('name', $permissions)->get());
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $after = collect($permissions)->sort()->values()->all();

        $this->logger->log('roles', 'permissions_synced', $role, "Permissions of {$role->name} changed", [
            'added' => array_values(array_diff($after, $before)),
            'removed' => array_values(array_diff($before, $after)),
        ]);

        return $role->loadCount(['users', 'permissions']);
    }

    /**
     * A non-Super-Admin actor may only grant permissions they hold themselves (already-granted ones stay).
     *
     * @param  list<string>  $permissions
     */
    private function guardGrantable(array $permissions, User $actor, ?Role $role = null): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }

        $allowed = $actor->getAllPermissions()->pluck('name')
            ->merge($role?->permissions()->pluck('name') ?? []);

        if (collect($permissions)->diff($allowed)->isNotEmpty()) {
            throw new DomainException(__('messages.cannot_grant_permission'), 'cannot_grant_permission', 403);
        }
    }

    private function uniqueName(string $label): string
    {
        $base = Str::slug($label, '_') ?: 'role';
        $name = $base;
        $i = 2;

        while (Role::query()->where('name', $name)->exists()) {
            $name = $base.'_'.$i++;
        }

        return $name;
    }
}
