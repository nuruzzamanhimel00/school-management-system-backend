<?php

use App\Enums\SystemRole;
use App\Models\ActivityLog;
use App\Models\Period;
use App\Models\Shift;

it('requires the academic permission for every setup list', function () {
    signInAs(SystemRole::Accountant);

    foreach (['shifts', 'departments', 'classrooms', 'subjects', 'class-subjects', 'periods', 'holidays', 'syllabi'] as $uri) {
        $this->getJson("/api/v1/admin/$uri")->assertForbidden();
    }

    $this->postJson('/api/v1/admin/shifts', ['name' => 'X'])->assertForbidden();

    // Fee screens filter by session, class, section and group, so the accountant may read just those.
    foreach (['academic-sessions', 'classes', 'sections', 'academic-groups'] as $uri) {
        $this->getJson("/api/v1/admin/$uri")->assertOk();
    }
});

it('lets the principal read but not change academic data', function () {
    signInAs(SystemRole::Principal);
    Shift::factory()->create();

    $this->getJson('/api/v1/admin/shifts')->assertOk();
    $this->postJson('/api/v1/admin/shifts', ['name' => 'Evening', 'start_time' => '14:00', 'end_time' => '18:00'])->assertForbidden();
});

it('keeps teachers, students and parents out of the admin academic API', function (SystemRole $role) {
    signInAs($role);

    $this->getJson('/api/v1/admin/shifts')->assertForbidden()->assertJsonPath('code', 'wrong_panel');
})->with([SystemRole::Teacher, SystemRole::Student, SystemRole::Guardian]);

it('creates, lists, shows, updates and deletes a shift with audit entries', function () {
    signInAs(SystemRole::Admin);

    $id = $this->postJson('/api/v1/admin/shifts', ['name' => 'Evening', 'name_bn' => 'সন্ধ্যা', 'start_time' => '14:00', 'end_time' => '18:00'])
        ->assertCreated()
        ->assertJsonPath('data.start_time', '14:00')
        ->assertJsonPath('data.is_active', true)
        ->json('data.id');

    $this->getJson('/api/v1/admin/shifts')->assertOk()->assertJsonPath('meta.total', 1);
    $this->getJson("/api/v1/admin/shifts/$id")->assertOk()->assertJsonPath('data.name', 'Evening');

    $this->putJson("/api/v1/admin/shifts/$id", ['name' => 'Evening', 'start_time' => '15:00', 'end_time' => '19:00', 'is_active' => false])
        ->assertOk()->assertJsonPath('data.start_time', '15:00')->assertJsonPath('data.is_active', false);

    $this->deleteJson("/api/v1/admin/shifts/$id")->assertNoContent();
    $this->getJson("/api/v1/admin/shifts/$id")->assertNotFound();

    expect(ActivityLog::query()->where('module', 'academic')->pluck('action')->all())->toContain('created', 'updated', 'deleted');
});

it('validates shifts: unique name and end after start', function () {
    signInAs(SystemRole::Admin);
    Shift::factory()->create(['name' => 'Morning']);

    $this->postJson('/api/v1/admin/shifts', ['name' => 'Morning', 'start_time' => '08:00', 'end_time' => '07:00'])
        ->assertUnprocessable()->assertJsonValidationErrors(['name', 'end_time']);
});

it('searches, filters, sorts and paginates', function () {
    signInAs(SystemRole::Admin);
    Shift::factory()->create(['name' => 'Alpha', 'is_active' => true]);
    Shift::factory()->create(['name' => 'Beta', 'is_active' => false]);
    Shift::factory()->create(['name' => 'Gamma', 'is_active' => true]);

    $this->getJson('/api/v1/admin/shifts?search=amm')->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/admin/shifts?filter[is_active]=false')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Beta');
    $this->getJson('/api/v1/admin/shifts?sort=-name')->assertJsonPath('data.0.name', 'Gamma');
    $this->getJson('/api/v1/admin/shifts?per_page=2')->assertJsonCount(2, 'data')->assertJsonPath('meta.last_page', 2);
    $this->getJson('/api/v1/admin/shifts?sort=password')->assertOk(); // unknown sort column falls back safely
});

it('blocks deleting a record that is still in use', function () {
    signInAs(SystemRole::Admin);
    $shift = Shift::factory()->create();
    Period::factory()->create(['shift_id' => $shift->id]);

    $this->deleteJson("/api/v1/admin/shifts/{$shift->id}")
        ->assertConflict()->assertJsonPath('code', 'in_use');

    expect(Shift::query()->count())->toBe(1);
});

it('returns dropdown options', function () {
    signInAs(SystemRole::Admin);
    Shift::factory()->create(['name' => 'Morning', 'name_bn' => 'সকাল']);

    $this->getJson('/api/v1/admin/options/shifts')->assertOk()
        ->assertJsonPath('data.0.label', 'Morning')->assertJsonPath('data.0.label_bn', 'সকাল');
});

it('rejects overlapping periods in the same shift but allows them across shifts', function () {
    signInAs(SystemRole::Admin);
    $morning = Shift::factory()->create();
    $day = Shift::factory()->create();

    $payload = ['shift_id' => $morning->id, 'name' => 'P1', 'start_time' => '08:00', 'end_time' => '08:40', 'sort_order' => 1];
    $this->postJson('/api/v1/admin/periods', $payload)->assertCreated();

    $this->postJson('/api/v1/admin/periods', ['name' => 'P2', 'start_time' => '08:30', 'end_time' => '09:10', 'sort_order' => 2] + $payload)
        ->assertUnprocessable()->assertJsonValidationErrors('start_time');

    $this->postJson('/api/v1/admin/periods', ['shift_id' => $day->id, 'name' => 'P1', 'start_time' => '08:30', 'end_time' => '09:10', 'sort_order' => 1])->assertCreated();

    $this->postJson('/api/v1/admin/periods', ['name' => 'P1 again', 'start_time' => '09:00', 'end_time' => '09:40'] + $payload)
        ->assertUnprocessable()->assertJsonValidationErrors('sort_order');
});
