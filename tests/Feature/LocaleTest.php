<?php

use App\Enums\SystemRole;

it('answers validation errors in Bangla when Accept-Language is bn', function () {
    $response = $this->withHeader('Accept-Language', 'bn')->postJson('/api/v1/auth/login', []);

    $response->assertUnprocessable()->assertHeader('Content-Language', 'bn');
    expect($response->json('errors.login.0'))->toContain('ইমেইল / ফোন');
});

it('answers in English by default', function () {
    $response = $this->postJson('/api/v1/auth/login', []);

    $response->assertHeader('Content-Language', 'en');
    expect($response->json('errors.login.0'))->toBe('The login field is required.');
});

it('falls back to the user preference when no header is sent', function () {
    $user = userWithRole(SystemRole::Admin, ['locale' => 'bn']);
    $token = $user->createToken('t')->plainTextToken;

    // Symfony's test request defaults to Accept-Language "en-us"; clear it to simulate a client that sends none.
    $this->withToken($token)->withHeader('Accept-Language', '')->getJson('/api/v1/auth/me')->assertHeader('Content-Language', 'bn');
});

it('prefers the header over the user preference and ignores unsupported languages', function () {
    $user = userWithRole(SystemRole::Admin, ['locale' => 'bn']);
    $token = $user->createToken('t')->plainTextToken;

    $this->withToken($token)->withHeader('Accept-Language', 'en-US,en;q=0.9')->getJson('/api/v1/auth/me')->assertHeader('Content-Language', 'en');
    $this->withToken($token)->withHeader('Accept-Language', 'fr')->getJson('/api/v1/auth/me')->assertHeader('Content-Language', 'bn');
});

it('translates domain errors', function () {
    userWithRole(SystemRole::Admin, ['email' => 'a@school.test', 'password' => 'secret-pass', 'status' => 'inactive']);

    $this->withHeader('Accept-Language', 'bn')
        ->postJson('/api/v1/auth/login', ['login' => 'a@school.test', 'password' => 'secret-pass'])
        ->assertForbidden()
        ->assertJsonPath('message', __('messages.account_inactive', [], 'bn'));
});
