<?php

use App\Enums\SystemRole;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Support\SettingsRepository;

it('returns defaults for a group that was never saved', function () {
    signInAs(SystemRole::SuperAdmin);

    $this->getJson('/api/v1/admin/settings/general')
        ->assertOk()
        ->assertJsonPath('data.timezone', 'Asia/Dhaka')
        ->assertJsonPath('data.default_locale', 'en');
});

it('saves a group, returns it and audits the changed keys', function () {
    signInAs(SystemRole::SuperAdmin);

    $this->putJson('/api/v1/admin/settings/institution', ['name' => 'Green Valley School', 'name_bn' => 'গ্রিন ভ্যালি স্কুল', 'email' => 'info@gv.test'])
        ->assertOk()->assertJsonPath('data.name', 'Green Valley School');

    expect(app(SettingsRepository::class)->get('institution', 'name_bn'))->toBe('গ্রিন ভ্যালি স্কুল');

    $log = ActivityLog::where('module', 'settings')->first();
    expect($log->properties['group'])->toBe('institution')->and($log->properties['keys'])->toContain('name', 'email');
});

it('validates settings per group', function () {
    signInAs(SystemRole::SuperAdmin);

    $this->putJson('/api/v1/admin/settings/general', ['timezone' => 'Mars/Phobos', 'default_locale' => 'fr'])
        ->assertUnprocessable()->assertJsonValidationErrors(['timezone', 'default_locale']);

    $this->putJson('/api/v1/admin/settings/institution', ['email' => 'not-an-email'])->assertJsonValidationErrors('email');
});

it('ignores unknown keys and 404s on unknown groups', function () {
    signInAs(SystemRole::SuperAdmin);

    $this->putJson('/api/v1/admin/settings/institution', ['name' => 'X', 'evil' => 'y'])->assertOk()->assertJsonMissingPath('data.evil');
    expect(Setting::where('key', 'evil')->exists())->toBeFalse();

    $this->getJson('/api/v1/admin/settings/nope')->assertNotFound();
    $this->putJson('/api/v1/admin/settings/nope', ['a' => 1])->assertNotFound();
});

it('stores the mail password encrypted and never returns it', function () {
    signInAs(SystemRole::SuperAdmin);

    $this->putJson('/api/v1/admin/settings/mail', ['host' => 'smtp.test', 'password' => 's3cret'])
        ->assertOk()
        ->assertJsonPath('data.password_set', true)
        ->assertJsonMissingPath('data.password');

    $raw = Setting::where('group', 'mail')->where('key', 'password')->value('value');
    expect($raw)->not->toBe('s3cret')->and(app(SettingsRepository::class)->get('mail', 'password'))->toBe('s3cret');

    // An empty password keeps the stored secret, as long as the server stays the same (see Security/AccountTest).
    $this->putJson('/api/v1/admin/settings/mail', ['host' => 'smtp.test', 'password' => '', 'port' => '465'])->assertOk();
    expect(app(SettingsRepository::class)->get('mail', 'password'))->toBe('s3cret');

    expect(json_encode(ActivityLog::where('module', 'settings')->pluck('properties')))->not->toContain('s3cret');
});

it('lets read-only roles view but not change settings', function () {
    signInWithPermissions(['settings.general.read']);

    $this->getJson('/api/v1/admin/settings/general')->assertOk();
    $this->putJson('/api/v1/admin/settings/general', ['currency' => 'USD'])->assertForbidden();
});

it('lets the default Admin role read and update settings', function () {
    signInAs(SystemRole::Admin);

    $this->putJson('/api/v1/admin/settings/general', ['currency' => 'USD'])->assertOk()->assertJsonPath('data.currency', 'USD');
});
