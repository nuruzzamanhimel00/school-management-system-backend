<?php

use App\Enums\SystemRole;
use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\User;

function adminPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'New Admin',
        'email' => 'new.admin@school.test',
        'phone' => '01712345678',
        'password' => 'password-123',
        'roles' => [Role::where('name', 'admin')->value('id')],
    ], $overrides);
}

it('requires the permission for every admin account action', function () {
    signInAs(SystemRole::Principal); // has dashboard only

    $this->getJson('/api/v1/admin/admins')->assertForbidden();
    $this->postJson('/api/v1/admin/admins', adminPayload())->assertForbidden();
});

it('denies the admin endpoints to teachers, students and parents (wrong panel)', function (SystemRole $role) {
    signInAs($role);

    $this->getJson('/api/v1/admin/admins')->assertForbidden()->assertJsonPath('code', 'wrong_panel');
})->with([SystemRole::Teacher, SystemRole::Student, SystemRole::Guardian]);

it('lists only admin-side accounts with paging, search, filters and sort', function () {
    signInAs(SystemRole::SuperAdmin, attributes: ['name' => 'Root']);
    userWithRole(SystemRole::Admin, ['name' => 'Alice Admin']);
    userWithRole(SystemRole::Accountant, ['name' => 'Bob Accounts', 'status' => 'inactive']);
    userWithRole(SystemRole::Teacher, ['name' => 'Tina Teacher']);

    $this->getJson('/api/v1/admin/admins')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonStructure(['data' => [['id', 'name', 'email', 'status', 'roles']], 'meta' => ['total', 'per_page', 'current_page'], 'links']);

    $this->getJson('/api/v1/admin/admins?search=alice')->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/admin/admins?filter[status]=inactive')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Bob Accounts');
    $this->getJson('/api/v1/admin/admins?filter[role]=accountant')->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/admin/admins?sort=name&per_page=2')->assertJsonPath('data.0.name', 'Alice Admin')->assertJsonPath('meta.per_page', 2);
    $this->getJson('/api/v1/admin/admins?per_page=9999')->assertJsonPath('meta.per_page', 100);
});

it('creates an admin with roles, forcing a password change and writing an audit entry', function () {
    signInAs(SystemRole::SuperAdmin);

    $response = $this->postJson('/api/v1/admin/admins', adminPayload())
        ->assertCreated()
        ->assertHeader('Location')
        ->assertJsonPath('data.email', 'new.admin@school.test')
        ->assertJsonPath('data.roles.0.name', 'admin');

    $user = User::find($response->json('data.id'));
    expect($user->must_change_password)->toBeTrue()
        ->and($user->hasRole('admin'))->toBeTrue()
        ->and(ActivityLog::where('module', 'admins')->where('action', 'created')->count())->toBe(1);
});

it('validates admin creation', function () {
    signInAs(SystemRole::SuperAdmin);
    userWithRole(SystemRole::Admin, ['email' => 'dup@school.test']);

    $this->postJson('/api/v1/admin/admins', [])->assertUnprocessable()->assertJsonValidationErrors(['name', 'email', 'password', 'roles']);
    $this->postJson('/api/v1/admin/admins', adminPayload(['email' => 'dup@school.test']))->assertJsonValidationErrors('email');
    $this->postJson('/api/v1/admin/admins', adminPayload(['password' => 'short']))->assertJsonValidationErrors('password');
    $this->postJson('/api/v1/admin/admins', adminPayload(['roles' => [Role::where('name', 'teacher')->value('id')]]))->assertJsonValidationErrors('roles.0');
});

it('shows, updates and re-roles an admin', function () {
    signInAs(SystemRole::SuperAdmin);
    $target = userWithRole(SystemRole::Admin, ['name' => 'Old']);

    $this->getJson("/api/v1/admin/admins/{$target->id}")->assertOk()->assertJsonPath('data.name', 'Old');

    $this->putJson("/api/v1/admin/admins/{$target->id}", [
        'name' => 'Renamed',
        'roles' => [Role::where('name', 'accountant')->value('id')],
    ])->assertOk()->assertJsonPath('data.name', 'Renamed')->assertJsonPath('data.roles.0.name', 'accountant');

    expect($target->refresh()->hasRole('admin'))->toBeFalse();
});

it('returns 404 when an admin endpoint addresses a teacher account', function () {
    signInAs(SystemRole::SuperAdmin);
    $teacher = userWithRole(SystemRole::Teacher);

    $this->getJson("/api/v1/admin/admins/{$teacher->id}")->assertNotFound();
    $this->deleteJson("/api/v1/admin/admins/{$teacher->id}")->assertNotFound();
});

it('deactivating revokes the target tokens', function () {
    signInAs(SystemRole::SuperAdmin);
    $target = userWithRole(SystemRole::Admin);
    $target->createToken('t');

    $this->putJson("/api/v1/admin/admins/{$target->id}/status", ['status' => 'inactive'])
        ->assertOk()->assertJsonPath('data.status', 'inactive');

    expect($target->tokens()->count())->toBe(0)->and($target->refresh()->isActive())->toBeFalse();
});

it('soft deletes an admin', function () {
    signInAs(SystemRole::SuperAdmin);
    $target = userWithRole(SystemRole::Admin);

    $this->deleteJson("/api/v1/admin/admins/{$target->id}")->assertNoContent();

    expect(User::withTrashed()->find($target->id)->trashed())->toBeTrue();
    $this->getJson("/api/v1/admin/admins/{$target->id}")->assertNotFound();
});

it('stops the sole active Super Admin from removing their own Super Admin role', function () {
    $me = signInAs(SystemRole::SuperAdmin);
    userWithRole(SystemRole::SuperAdmin, ['status' => 'inactive']); // inactive peers do not count

    $this->putJson("/api/v1/admin/admins/{$me->id}", ['roles' => [Role::where('name', 'admin')->value('id')]])
        ->assertStatus(409)->assertJsonPath('code', 'last_super_admin');

    expect($me->refresh()->isSuperAdmin())->toBeTrue();
});

it('allows deactivating a Super Admin while another active one remains', function () {
    signInAs(SystemRole::SuperAdmin);
    $peer = userWithRole(SystemRole::SuperAdmin);

    $this->putJson("/api/v1/admin/admins/{$peer->id}/status", ['status' => 'inactive'])->assertOk();

    expect($peer->refresh()->isActive())->toBeFalse();
});

it('lets nobody deactivate or delete themselves', function () {
    $me = signInAs(SystemRole::SuperAdmin);
    userWithRole(SystemRole::SuperAdmin);

    $this->putJson("/api/v1/admin/admins/{$me->id}/status", ['status' => 'inactive'])->assertStatus(409)->assertJsonPath('code', 'cannot_modify_self');
    $this->deleteJson("/api/v1/admin/admins/{$me->id}")->assertStatus(409)->assertJsonPath('code', 'cannot_modify_self');
});

it('stops a non-Super-Admin from granting Super Admin or touching Super Admin accounts', function () {
    signInWithPermissions(['admins.accounts.read', 'admins.accounts.create', 'admins.accounts.update', 'admins.accounts.delete']);
    $super = userWithRole(SystemRole::SuperAdmin);

    $this->postJson('/api/v1/admin/admins', adminPayload(['roles' => [Role::where('name', 'super_admin')->value('id')]]))
        ->assertForbidden()->assertJsonPath('code', 'super_admin_only');

    $this->putJson("/api/v1/admin/admins/{$super->id}", ['name' => 'Hacked'])->assertForbidden();
    $this->putJson("/api/v1/admin/admins/{$super->id}/status", ['status' => 'inactive'])->assertForbidden();
    $this->deleteJson("/api/v1/admin/admins/{$super->id}")->assertForbidden();
});

it('stops a non-Super-Admin from assigning a role with permissions they lack', function () {
    signInWithPermissions(['admins.accounts.read', 'admins.accounts.create']);

    // The accountant default role has dashboard.overview.read which the actor lacks.
    $this->postJson('/api/v1/admin/admins', adminPayload(['roles' => [Role::where('name', 'accountant')->value('id')]]))
        ->assertForbidden()->assertJsonPath('code', 'cannot_grant_permission');
});
