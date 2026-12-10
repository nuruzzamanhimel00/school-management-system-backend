<?php

use App\Enums\SystemRole;
use App\Models\EmailLog;
use App\Models\Guardian;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Mail::fake();
});

function guardianPayload(array $overrides = []): array
{
    return array_merge(['name' => 'Karim Uddin', 'phone' => '01712345678'], $overrides);
}

it('requires guardian permissions', function () {
    signInAs(SystemRole::Teacher);
    $this->getJson('/api/v1/admin/guardians')->assertForbidden();

    signInAs(SystemRole::Accountant);
    $this->getJson('/api/v1/admin/guardians')->assertOk();
    $this->postJson('/api/v1/admin/guardians', guardianPayload())->assertForbidden();
});

it('creates a guardian with links to students and a login', function () {
    $fx = routineFixture();
    $kid = enrollStudent($fx)->student;
    signInAs(SystemRole::Admin);

    $this->postJson('/api/v1/admin/guardians', guardianPayload([
        'email' => 'karim@school.test', 'create_account' => true,
        'student_links' => [['student_id' => $kid->id, 'relation' => 'father', 'is_primary' => true]],
    ]))->assertCreated()->assertJsonPath('data.has_account', true)->assertJsonPath('data.students.0.relation', 'father')->assertJsonPath('data.students_count', 1);

    expect(User::query()->where('email', 'karim@school.test')->firstOrFail()->hasRole('guardian'))->toBeTrue()
        ->and(EmailLog::query()->where('type', 'account_created')->count())->toBe(1);
});

it('validates guardian data and refuses a login without an e-mail', function () {
    signInAs(SystemRole::Admin);
    makeTeacher()->user->update(['email' => 'taken@school.test']);

    $this->postJson('/api/v1/admin/guardians', guardianPayload(['phone' => '123', 'nid' => '1']))->assertUnprocessable()->assertJsonValidationErrors(['phone', 'nid']);
    $this->postJson('/api/v1/admin/guardians', guardianPayload(['email' => 'taken@school.test']))->assertUnprocessable()->assertJsonValidationErrors('email');
    $this->postJson('/api/v1/admin/guardians', guardianPayload(['create_account' => true]))->assertUnprocessable()->assertJsonPath('code', 'email_required');
    expect(Guardian::query()->count())->toBe(0);
});

it('links and unlinks students, keeping one primary guardian', function () {
    $fx = routineFixture();
    $kid = enrollStudent($fx)->student;
    $a = Guardian::factory()->create();
    $b = Guardian::factory()->create();
    signInAs(SystemRole::Admin);

    $this->postJson("/api/v1/admin/guardians/{$a->id}/students", ['student_id' => $kid->id, 'relation' => 'father', 'is_primary' => true])->assertOk();
    $this->postJson("/api/v1/admin/guardians/{$b->id}/students", ['student_id' => $kid->id, 'relation' => 'mother', 'is_primary' => true, 'can_receive_email' => false])->assertOk();

    expect($kid->guardians()->wherePivot('is_primary', true)->pluck('guardians.id')->all())->toBe([$b->id]);

    $this->deleteJson("/api/v1/admin/guardians/{$b->id}/students/{$kid->id}")->assertOk()->assertJsonPath('data.students_count', 0);
    $this->deleteJson("/api/v1/admin/guardians/{$b->id}")->assertNoContent();
    $this->deleteJson("/api/v1/admin/guardians/{$a->id}")->assertConflict()->assertJsonPath('code', 'in_use');
});

it('gives an existing guardian a login and resets the password', function () {
    $guardian = Guardian::factory()->create(['email' => 'kind@school.test']);
    signInAs(SystemRole::Admin);

    $this->postJson("/api/v1/admin/guardians/{$guardian->id}/account")->assertOk()->assertJsonPath('data.has_account', true);
    $this->postJson("/api/v1/admin/guardians/{$guardian->id}/account")->assertUnprocessable()->assertJsonPath('code', 'guardian_account_exists');
    $this->postJson("/api/v1/admin/guardians/{$guardian->id}/reset-password", ['password' => 'NewPass@123'])->assertNoContent();

    $this->postJson('/api/v1/auth/login', ['login' => 'kind@school.test', 'password' => 'NewPass@123'])->assertOk()->assertJsonPath('data.panel', 'parent');
});

it('filters guardians by student and search', function () {
    $fx = routineFixture();
    $kid = enrollStudent($fx)->student;
    $mine = Guardian::factory()->create(['name' => 'Mine Parent']);
    Guardian::factory()->create(['name' => 'Other Parent']);
    $kid->guardians()->attach($mine->id, ['relation' => 'father', 'is_primary' => true, 'can_receive_email' => true]);
    signInAs(SystemRole::Admin);

    $this->getJson('/api/v1/admin/guardians?filter[student_id]='.$kid->id)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Mine Parent');
    $this->getJson('/api/v1/admin/guardians?search=Other')->assertOk()->assertJsonCount(1, 'data');
});

// ---------------------------------------------------------------------------------------------
// Parent panel
// ---------------------------------------------------------------------------------------------

it('keeps the parent panel for guardians with a profile', function () {
    signInAs(SystemRole::Admin);
    $this->getJson('/api/v1/parent/dashboard')->assertForbidden()->assertJsonPath('code', 'wrong_panel');

    signInAs(SystemRole::Guardian);
    $this->getJson('/api/v1/parent/dashboard')->assertForbidden()->assertJsonPath('code', 'guardian_profile_missing');
});

it('shows a guardian only their own children', function () {
    $fx = routineFixture();
    $mine = guardianWithChild($fx);
    $stranger = enrollStudent($fx)->student;
    Sanctum::actingAs($mine['user']);

    $this->getJson('/api/v1/parent/children')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine['student']->id);
    $this->getJson("/api/v1/parent/children/{$mine['student']->id}")->assertOk()->assertJsonPath('data.enrollment.roll_no', 1);
    $this->getJson("/api/v1/parent/children/{$stranger->id}")->assertNotFound()->assertJsonPath('code', 'child_not_found');
    $this->getJson("/api/v1/parent/children/{$stranger->id}/attendance")->assertNotFound();

    $this->getJson('/api/v1/parent/dashboard')->assertOk()->assertJsonCount(1, 'data.children')->assertJsonPath('data.children.0.attendance_today', null);
});
