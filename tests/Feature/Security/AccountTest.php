<?php

use App\Enums\SystemRole;
use App\Models\User;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Support\Facades\Hash;

it('does not let a delegated admin take over a more privileged account', function () {
    $principal = userWithRole(SystemRole::Principal, ['email' => 'principal@school.test']);
    $password = $principal->password;
    signInWithPermissions(['admins.accounts.read', 'admins.accounts.update', 'admins.accounts.delete']);

    $this->putJson("/api/v1/admin/admins/{$principal->id}", ['password' => 'taken-over-123', 'email' => 'mine@school.test'])
        ->assertForbidden()->assertJsonPath('code', 'account_more_privileged');
    $this->putJson("/api/v1/admin/admins/{$principal->id}/status", ['status' => 'inactive'])->assertForbidden();
    $this->deleteJson("/api/v1/admin/admins/{$principal->id}")->assertForbidden();

    expect($principal->refresh()->password)->toBe($password)->and($principal->email)->toBe('principal@school.test');
});

it('still lets a delegated admin manage accounts that can do no more than they can', function () {
    $actor = signInWithPermissions(['admins.accounts.read', 'admins.accounts.update']);
    $peer = userWithRole($actor->roles()->firstOrFail()->name);

    $this->putJson("/api/v1/admin/admins/{$peer->id}", ['name' => 'Renamed'])->assertOk()->assertJsonPath('data.name', 'Renamed');
});

it('hashes the password even when the account does not exist', function () {
    Hash::spy();

    $this->postJson('/api/v1/auth/login', ['login' => 'nobody@school.test', 'password' => 'secret'])->assertStatus(422);

    Hash::shouldHaveReceived('check')->once();
});

it('asks for the SMTP password again before sending it to another server', function () {
    signInAs(SystemRole::SuperAdmin);
    $url = '/api/v1/admin/settings/mail';
    $this->putJson($url, ['host' => 'smtp.school.test', 'password' => 'secret'])->assertOk();

    $this->putJson($url, ['host' => 'smtp.elsewhere.test', 'password' => ''])->assertUnprocessable()->assertJsonValidationErrors('password');
    $this->putJson($url, ['host' => 'smtp.school.test', 'password' => '', 'from_name' => 'School'])->assertOk();
    $this->putJson($url, ['host' => 'smtp.elsewhere.test', 'password' => 'new-secret'])->assertOk()->assertJsonPath('data.host', 'smtp.elsewhere.test');
});

it('allows only the auth routes until a password set by someone else is replaced', function (SystemRole $role, string $url) {
    $user = signInAs($role, attributes: ['password' => 'Given@Password1', 'must_change_password' => true]);

    $this->getJson($url)->assertForbidden()->assertJsonPath('code', 'password_change_required');
    $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.user.must_change_password', true);
    $this->putJson('/api/v1/auth/password', [
        'current_password' => 'Given@Password1', 'password' => 'Chosen@Password1', 'password_confirmation' => 'Chosen@Password1',
    ])->assertSuccessful();

    expect($user->refresh()->must_change_password)->toBeFalse()
        ->and($this->getJson($url)->json('code'))->not->toBe('password_change_required');
})->with([
    'admin' => [SystemRole::SuperAdmin, '/api/v1/admin/admins'],
    'teacher' => [SystemRole::Teacher, '/api/v1/teacher/dashboard'],
    'student' => [SystemRole::Student, '/api/v1/student/dashboard'],
    'parent' => [SystemRole::Guardian, '/api/v1/parent/dashboard'],
]);

it('makes a seeded production Super Admin choose a new password', function () {
    config(['school.seed_admin.email' => 'owner@school.test', 'school.seed_admin.password' => 'From-Env@123']);
    $environment = $this->app['env'];
    $this->app['env'] = 'production';
    app(SuperAdminSeeder::class)->run();
    $this->app['env'] = $environment;

    expect(User::query()->where('email', 'owner@school.test')->firstOrFail()->must_change_password)->toBeTrue();
});
