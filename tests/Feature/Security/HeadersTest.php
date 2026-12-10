<?php

use App\Enums\SystemRole;

it('sends hardening headers and forbids storing signed-in responses', function () {
    signInAs(SystemRole::SuperAdmin);

    $this->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'")
        ->assertHeader('Cache-Control', 'no-store, private');
});

it('covers error responses too, and leaves public content cacheable', function () {
    $this->getJson('/api/v1/auth/me')->assertUnauthorized()->assertHeader('Cache-Control', 'no-store, private');
    $this->getJson('/api/v1/nowhere')->assertNotFound()->assertHeader('X-Content-Type-Options', 'nosniff');

    $response = $this->getJson('/api/v1/public/site')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

    expect($response->headers->get('Cache-Control'))->not->toContain('no-store');
});

it('asks browsers to stay on HTTPS only when served over it', function () {
    $this->getJson('/api/v1/public/site')->assertHeaderMissing('Strict-Transport-Security');
    $this->getJson('https://localhost/api/v1/public/site')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
});
