<?php

use App\Enums\SystemRole;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

it('logs in with email and returns a token, roles, permissions and panel', function () {
    userWithRole(SystemRole::Admin, ['email' => 'a@school.test', 'password' => 'secret-pass']);

    $this->postJson('/api/v1/auth/login', ['login' => 'a@school.test', 'password' => 'secret-pass'])
        ->assertOk()
        ->assertJsonStructure(['data' => ['token', 'expires_at', 'user' => ['id', 'email'], 'roles', 'permissions', 'panel']])
        ->assertJsonPath('data.panel', 'admin')
        ->assertJsonPath('data.roles.0', 'admin');

    expect(User::where('email', 'a@school.test')->first()->last_login_at)->not->toBeNull();
    expect(ActivityLog::where('action', 'login')->count())->toBe(1);
});

it('logs in with a phone number', function () {
    userWithRole(SystemRole::Principal, ['phone' => '01711000000', 'password' => 'secret-pass']);

    $this->postJson('/api/v1/auth/login', ['login' => '01711000000', 'password' => 'secret-pass'])
        ->assertOk()
        ->assertJsonPath('data.panel', 'admin');
});

it('rejects wrong credentials with a 422 on the login field and logs the failure', function () {
    userWithRole(SystemRole::Admin, ['email' => 'a@school.test', 'password' => 'secret-pass']);

    $this->postJson('/api/v1/auth/login', ['login' => 'a@school.test', 'password' => 'nope'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('login');

    expect(ActivityLog::where('action', 'login_failed')->count())->toBe(1);
});

it('rejects inactive accounts with 403 account_inactive', function () {
    userWithRole(SystemRole::Admin, ['email' => 'a@school.test', 'password' => 'secret-pass', 'status' => 'inactive']);

    $this->postJson('/api/v1/auth/login', ['login' => 'a@school.test', 'password' => 'secret-pass'])
        ->assertForbidden()
        ->assertJsonPath('code', 'account_inactive');
});

it('rejects accounts without any role', function () {
    User::factory()->create(['email' => 'a@school.test', 'password' => 'secret-pass']);

    $this->postJson('/api/v1/auth/login', ['login' => 'a@school.test', 'password' => 'secret-pass'])
        ->assertForbidden()
        ->assertJsonPath('code', 'no_role');
});

it('does not log in soft-deleted users', function () {
    $user = userWithRole(SystemRole::Admin, ['email' => 'a@school.test', 'password' => 'secret-pass']);
    $user->delete();

    $this->postJson('/api/v1/auth/login', ['login' => 'a@school.test', 'password' => 'secret-pass'])
        ->assertUnprocessable();
});

it('throttles login to five attempts per minute per login and IP', function () {
    RateLimiter::clear('a@school.test|127.0.0.1');

    foreach (range(1, 5) as $i) {
        $this->postJson('/api/v1/auth/login', ['login' => 'a@school.test', 'password' => 'x'])->assertUnprocessable();
    }

    $this->postJson('/api/v1/auth/login', ['login' => 'a@school.test', 'password' => 'x'])->assertStatus(429);
});

it('uses the issued token for /auth/me and revokes it on logout', function () {
    userWithRole(SystemRole::Admin, ['email' => 'a@school.test', 'password' => 'secret-pass']);

    $token = $this->postJson('/api/v1/auth/login', ['login' => 'a@school.test', 'password' => 'secret-pass'])->json('data.token');

    $this->withToken($token)->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.user.email', 'a@school.test')
        ->assertJsonMissingPath('data.token');

    $this->withToken($token)->postJson('/api/v1/auth/logout')->assertNoContent();

    expect(User::first()->tokens()->count())->toBe(0);
});

it('revokes every token on logout-all', function () {
    $user = userWithRole(SystemRole::Admin, ['email' => 'a@school.test', 'password' => 'secret-pass']);

    foreach (range(1, 3) as $i) {
        $user->createToken("device-$i");
    }

    $token = $this->postJson('/api/v1/auth/login', ['login' => 'a@school.test', 'password' => 'secret-pass'])->json('data.token');

    $this->withToken($token)->postJson('/api/v1/auth/logout-all')->assertNoContent();

    expect($user->tokens()->count())->toBe(0);
});

it('requires authentication for /auth/me', function () {
    $this->getJson('/api/v1/auth/me')->assertUnauthorized();
});

it('blocks and revokes the tokens of a user deactivated after login', function () {
    $user = userWithRole(SystemRole::Admin, ['email' => 'a@school.test', 'password' => 'secret-pass']);

    $token = $this->postJson('/api/v1/auth/login', ['login' => 'a@school.test', 'password' => 'secret-pass'])->json('data.token');

    $user->forceFill(['status' => 'inactive'])->save();

    $this->withToken($token)->getJson('/api/v1/auth/me')
        ->assertForbidden()
        ->assertJsonPath('code', 'account_inactive');

    expect($user->tokens()->count())->toBe(0);
});

it('lists every permission for a Super Admin and only granted ones for others', function () {
    $super = userWithRole(SystemRole::SuperAdmin);
    $admin = userWithRole(SystemRole::Admin);

    $this->actingAs($super, 'sanctum')->getJson('/api/v1/auth/me')
        ->assertJsonFragment(['admins.roles.delete']);

    $this->actingAs($admin, 'sanctum')->getJson('/api/v1/auth/me')
        ->assertJsonFragment(['settings.general.read'])
        ->assertJsonMissing(['admins.roles.delete']);
});
