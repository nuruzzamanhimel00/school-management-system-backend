<?php

use App\Enums\SystemRole;
use App\Models\ActivityLog;
use App\Models\Role;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;

it('seeds the eight system roles with the permission catalog', function () {
    expect(Role::where('is_system', true)->count())->toBe(8)
        ->and(Role::where('name', 'super_admin')->exists())->toBeTrue();
});

it('serves the permission catalog tree', function () {
    signInAs(SystemRole::SuperAdmin);

    $this->getJson('/api/v1/admin/permissions/catalog')
        ->assertOk()
        ->assertJsonPath('data.0.key', 'dashboard')
        ->assertJsonStructure(['data' => [['key', 'label_en', 'label_bn', 'submodules' => [['key', 'actions' => [['action', 'name', 'label_en', 'label_bn']]]]]]]);
});

it('lists roles with user and permission counts', function () {
    signInAs(SystemRole::SuperAdmin);

    $this->getJson('/api/v1/admin/roles')
        ->assertOk()
        ->assertJsonCount(8, 'data')
        ->assertJsonStructure(['data' => [['id', 'name', 'label_en', 'label_bn', 'is_system', 'users_count', 'permissions_count']]]);
});

it('creates a custom role with a generated machine name and permissions', function () {
    signInAs(SystemRole::SuperAdmin);

    $this->postJson('/api/v1/admin/roles', [
        'label_en' => 'Exam Controller',
        'label_bn' => 'পরীক্ষা নিয়ন্ত্রক',
        'permissions' => ['dashboard.overview.read', 'settings.general.read'],
    ])->assertCreated()
        ->assertJsonPath('data.name', 'exam_controller')
        ->assertJsonPath('data.is_system', false)
        ->assertJsonCount(2, 'data.permissions');

    $this->postJson('/api/v1/admin/roles', ['label_en' => 'Exam Controller'])->assertUnprocessable();
    $this->postJson('/api/v1/admin/roles', ['label_en' => 'X', 'permissions' => ['nope.nope.nope']])->assertJsonValidationErrors('permissions.0');
});

it('updates labels but never the machine name', function () {
    signInAs(SystemRole::SuperAdmin);
    $role = Role::where('name', 'admin')->first();

    $this->putJson("/api/v1/admin/roles/{$role->id}", ['label_en' => 'Administrator', 'name' => 'hacked'])
        ->assertOk()->assertJsonPath('data.label_en', 'Administrator')->assertJsonPath('data.name', 'admin');
});

it('blocks deleting system roles and roles that are in use', function () {
    signInAs(SystemRole::SuperAdmin);

    $this->deleteJson('/api/v1/admin/roles/'.Role::where('name', 'admin')->value('id'))
        ->assertStatus(409)->assertJsonPath('code', 'system_role_locked');

    $custom = Role::create(['name' => 'temp', 'guard_name' => 'web', 'label_en' => 'Temp']);
    userWithRole($custom->name);

    $this->deleteJson("/api/v1/admin/roles/{$custom->id}")->assertStatus(409)->assertJsonPath('code', 'role_in_use');

    $unused = Role::create(['name' => 'unused', 'guard_name' => 'web', 'label_en' => 'Unused']);
    $this->deleteJson("/api/v1/admin/roles/{$unused->id}")->assertNoContent();
});

it('syncs permissions, takes effect immediately and records added/removed in the audit log', function () {
    signInAs(SystemRole::SuperAdmin);
    $role = Role::where('name', 'principal')->first();
    $principal = userWithRole('principal');

    $this->putJson("/api/v1/admin/roles/{$role->id}/permissions", ['permissions' => ['dashboard.overview.read', 'logs.activity.read']])
        ->assertOk()->assertJsonCount(2, 'data.permissions');

    expect($principal->refresh()->can('logs.activity.read'))->toBeTrue();

    $log = ActivityLog::where('module', 'roles')->where('action', 'permissions_synced')->first();
    expect($log->properties['added'])->toBe(['logs.activity.read']);

    $this->putJson("/api/v1/admin/roles/{$role->id}/permissions", ['permissions' => []])->assertOk();
    expect($principal->refresh()->can('logs.activity.read'))->toBeFalse();
});

it('keeps the Super Admin role permissions locked', function () {
    signInAs(SystemRole::SuperAdmin);

    $this->putJson('/api/v1/admin/roles/'.Role::where('name', 'super_admin')->value('id').'/permissions', ['permissions' => []])
        ->assertStatus(409)->assertJsonPath('code', 'super_admin_permissions_locked');
});

it('stops a delegated admin from granting permissions they do not hold', function () {
    signInWithPermissions(['admins.roles.read', 'admins.roles.update', 'admins.roles.create', 'dashboard.overview.read']);
    $role = Role::where('name', 'principal')->first();

    $this->putJson("/api/v1/admin/roles/{$role->id}/permissions", ['permissions' => ['dashboard.overview.read', 'admins.roles.delete']])
        ->assertForbidden()->assertJsonPath('code', 'cannot_grant_permission');

    $this->putJson("/api/v1/admin/roles/{$role->id}/permissions", ['permissions' => ['dashboard.overview.read']])->assertOk();

    $this->postJson('/api/v1/admin/roles', ['label_en' => 'Sneaky', 'permissions' => ['admins.roles.delete']])
        ->assertForbidden();
});

it('requires role permissions for the role endpoints', function () {
    signInAs(SystemRole::Admin); // admin default lacks admins.roles.*

    $this->getJson('/api/v1/admin/roles')->assertForbidden();
    $this->getJson('/api/v1/admin/permissions/catalog')->assertForbidden();
});

it('serves role options for dropdowns without teacher/student/parent roles', function () {
    signInAs(SystemRole::SuperAdmin);

    $names = collect($this->getJson('/api/v1/admin/options/roles')->assertOk()->json('data'))->pluck('name');

    expect($names)->toContain('admin')->not->toContain('teacher')->not->toContain('student')->not->toContain('guardian');
});

it('re-running the seeders is idempotent and does not overwrite matrix edits', function () {
    $role = Role::where('name', 'principal')->first();
    $role->syncPermissions(['logs.activity.read']);

    $this->seed([PermissionSeeder::class, RoleSeeder::class]);

    expect(Role::where('is_system', true)->count())->toBe(8)
        ->and($role->refresh()->permissions->pluck('name')->all())->toBe(['logs.activity.read']);
});
