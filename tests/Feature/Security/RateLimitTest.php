<?php

use App\Models\ContactMessage;

function contactPayload(): array
{
    return ['name' => 'Visitor', 'email' => 'visitor@example.test', 'subject' => 'Hello', 'message' => 'A question.'];
}

function postContactFrom(string $connecting, ?string $forwarded = null)
{
    return test()->withServerVariables(['REMOTE_ADDR' => $connecting])
        ->postJson('/api/v1/public/contact', contactPayload(), $forwarded === null ? [] : ['X-Forwarded-For' => $forwarded]);
}

it('takes the visitor address from a trusted proxy only', function () {
    config(['security.trusted_proxies' => ['10.0.0.1']]);

    postContactFrom('10.0.0.1', '203.0.113.7')->assertCreated();
    expect(ContactMessage::query()->latest('id')->value('ip_address'))->toBe('203.0.113.7');

    postContactFrom('198.51.100.2', '203.0.113.9')->assertCreated();
    expect(ContactMessage::query()->latest('id')->value('ip_address'))->toBe('198.51.100.2');
});

it('ignores the forwarded address when no proxy is trusted', function () {
    config(['security.trusted_proxies' => []]);

    postContactFrom('10.0.0.1', '203.0.113.7')->assertCreated();

    expect(ContactMessage::query()->latest('id')->value('ip_address'))->toBe('10.0.0.1');
});

it('limits public writes for each visitor behind the proxy separately', function () {
    config(['security.trusted_proxies' => ['10.0.0.1']]);

    foreach (range(1, 5) as $attempt) {
        postContactFrom('10.0.0.1', '203.0.113.7')->assertCreated();
    }

    postContactFrom('10.0.0.1', '203.0.113.7')->assertStatus(429);
    postContactFrom('10.0.0.1', '203.0.113.8')->assertCreated();
});

it('caps public writes per day', function () {
    config(['security.limits.public_write_per_day' => 2]);

    postContactFrom('10.0.0.5')->assertCreated();
    postContactFrom('10.0.0.5')->assertCreated();
    $this->travel(5)->minutes();

    postContactFrom('10.0.0.5')->assertStatus(429);
});

it('allows enough public reads for the website server', function () {
    $this->getJson('/api/v1/public/site')->assertOk()->assertHeader('X-RateLimit-Limit', '300');
});

it('stops one address from trying many accounts', function () {
    config(['security.limits.login_per_ip_per_minute' => 3]);

    foreach (['a', 'b', 'c'] as $name) {
        $this->postJson('/api/v1/auth/login', ['login' => "$name@school.test", 'password' => 'x'])->assertStatus(422);
    }

    $this->postJson('/api/v1/auth/login', ['login' => 'd@school.test', 'password' => 'x'])->assertStatus(429);
});

it('stops one address from requesting reset links for many accounts', function () {
    config(['security.limits.password_reset_per_ip_per_minute' => 2]);

    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'a@school.test'])->assertOk();
    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'b@school.test'])->assertOk();

    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'c@school.test'])->assertStatus(429);
});

it('limits guesses at one account even when the address keeps changing', function () {
    config(['security.limits.login_per_account_per_15_minutes' => 6]);
    $attempt = fn (int $host, string $login) => $this->withServerVariables(['REMOTE_ADDR' => "203.0.113.$host"])
        ->postJson('/api/v1/auth/login', ['login' => $login, 'password' => 'wrong']);

    foreach (range(1, 6) as $host) {
        $attempt($host, 'victim@school.test')->assertStatus(422);
    }

    $attempt(7, 'Víctim@School.test')->assertStatus(429);
    $attempt(7, 'someone.else@school.test')->assertStatus(422);

    $this->travel(16)->minutes();
    $attempt(8, 'victim@school.test')->assertStatus(422);
});

it('answers a malformed login or e-mail with a validation error', function () {
    $this->postJson('/api/v1/auth/login', ['login' => ['a'], 'password' => 'x'])->assertUnprocessable();
    $this->postJson('/api/v1/auth/forgot-password', ['email' => ['a']])->assertUnprocessable();
});
