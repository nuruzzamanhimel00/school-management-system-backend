<?php

use App\Enums\SystemRole;
use App\Models\ActivityLog;
use App\Support\ActivityLogger;

it('filters and paginates the activity log', function () {
    $admin = signInAs(SystemRole::SuperAdmin);
    $logger = app(ActivityLogger::class);

    $logger->log('admins', 'created', $admin, 'Created x');
    $logger->log('roles', 'updated', null, 'Updated role');
    $logger->log('roles', 'deleted', null, 'Deleted role');

    $this->getJson('/api/v1/admin/activity-logs')->assertOk()->assertJsonStructure(['data' => [['id', 'module', 'action', 'user', 'created_at']], 'meta', 'links']);
    $this->getJson('/api/v1/admin/activity-logs?filter[module]=roles')->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/admin/activity-logs?filter[action]=created')->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/admin/activity-logs?search=Deleted')->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/admin/activity-logs?per_page=1')->assertJsonPath('meta.total', 3)->assertJsonCount(1, 'data');
});

it('keeps the activity log behind its permission', function () {
    signInAs(SystemRole::Admin);

    $this->getJson('/api/v1/admin/activity-logs')->assertForbidden();

    expect(ActivityLog::count())->toBe(0);
});

it('shows only the dashboard cards the user may see', function () {
    signInWithPermissions(['dashboard.overview.read']);

    $this->getJson('/api/v1/admin/dashboard/summary')->assertOk()->assertExactJson(['data' => []]);
});

it('shows every card to a Super Admin', function () {
    signInAs(SystemRole::SuperAdmin);

    $this->getJson('/api/v1/admin/dashboard/summary')
        ->assertOk()
        ->assertJsonPath('data.admins.total', 1)
        ->assertJsonPath('data.roles.total', 8)
        ->assertJsonStructure(['data' => ['recent_activity']]);
});

it('keeps the dashboard behind its permission', function () {
    signInWithPermissions(['settings.general.read']);

    $this->getJson('/api/v1/admin/dashboard/summary')->assertForbidden();
});
