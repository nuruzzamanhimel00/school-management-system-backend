<?php

use App\Enums\SystemRole;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;

it('updates the own profile including locale and avatar', function () {
    Storage::fake('public');
    $user = signInAs(SystemRole::Admin);

    $this->post('/api/v1/auth/profile', [
        'name' => 'New Name',
        'phone' => '01800000000',
        'locale' => 'bn',
        'avatar' => UploadedFile::fake()->image('me.png', 100, 100),
    ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.user.name', 'New Name')
        ->assertJsonPath('data.locale', 'bn');

    $user->refresh();
    expect($user->image())->not->toBeNull();
    Storage::disk('public')->assertExists($user->image()->getPathRelativeToRoot());
});

it('rejects a non-image avatar and a duplicate phone', function () {
    Storage::fake('public');
    userWithRole(SystemRole::Teacher, ['phone' => '01711111111']);
    signInAs(SystemRole::Admin);

    $this->post('/api/v1/auth/profile', [
        'phone' => '01711111111',
        'avatar' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf'),
    ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['phone', 'avatar']);
});

it('changes the password, keeps the current token and revokes the others', function () {
    $user = userWithRole(SystemRole::Admin, ['password' => 'old-password', 'must_change_password' => true]);
    $other = $user->createToken('other');
    $token = $user->createToken('current')->plainTextToken;

    $this->withToken($token)->putJson('/api/v1/auth/password', [
        'current_password' => 'old-password',
        'password' => 'new-password-1',
        'password_confirmation' => 'new-password-1',
    ])->assertOk();

    $user->refresh();
    expect(Hash::check('new-password-1', $user->password))->toBeTrue()
        ->and($user->must_change_password)->toBeFalse()
        ->and($user->tokens()->count())->toBe(1)
        ->and($user->tokens()->whereKey($other->accessToken->id)->exists())->toBeFalse();
});

it('rejects a wrong current password and a mismatching confirmation', function () {
    $user = userWithRole(SystemRole::Admin, ['password' => 'old-password']);
    $token = $user->createToken('t')->plainTextToken;

    $this->withToken($token)->putJson('/api/v1/auth/password', [
        'current_password' => 'wrong',
        'password' => 'new-password-1',
        'password_confirmation' => 'new-password-1',
    ])->assertUnprocessable()->assertJsonValidationErrors('current_password');

    $this->withToken($token)->putJson('/api/v1/auth/password', [
        'current_password' => 'old-password',
        'password' => 'new-password-1',
        'password_confirmation' => 'different',
    ])->assertUnprocessable()->assertJsonValidationErrors('password');
});

it('queues a reset notification and answers generically whether or not the account exists', function () {
    Notification::fake();
    $user = userWithRole(SystemRole::Admin, ['email' => 'a@school.test']);

    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'a@school.test'])->assertOk();
    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'ghost@school.test'])->assertOk();

    Notification::assertSentTo($user, ResetPasswordNotification::class);
    Notification::assertCount(1);
});

it('resets the password with a valid token and revokes tokens', function () {
    $user = userWithRole(SystemRole::Admin, ['email' => 'a@school.test']);
    $user->createToken('old');
    $token = Password::broker()->createToken($user);

    $this->postJson('/api/v1/auth/reset-password', [
        'token' => $token,
        'email' => 'a@school.test',
        'password' => 'brand-new-pass',
        'password_confirmation' => 'brand-new-pass',
    ])->assertOk();

    expect(Hash::check('brand-new-pass', $user->refresh()->password))->toBeTrue()
        ->and($user->tokens()->count())->toBe(0);
});

it('rejects an invalid reset token', function () {
    userWithRole(SystemRole::Admin, ['email' => 'a@school.test']);

    $this->postJson('/api/v1/auth/reset-password', [
        'token' => 'bogus',
        'email' => 'a@school.test',
        'password' => 'brand-new-pass',
        'password_confirmation' => 'brand-new-pass',
    ])->assertUnprocessable()->assertJsonValidationErrors('email');
});

it('builds the reset link on the frontend URL using the user locale', function () {
    config(['app.frontend_url' => 'https://school.example']);
    $user = userWithRole(SystemRole::Admin, ['email' => 'a@school.test', 'locale' => 'bn']);

    $mail = (new ResetPasswordNotification('tok123'))->toMail($user);

    expect($mail->actionUrl)->toStartWith('https://school.example/bn/reset-password?token=tok123&email=a%40school.test');
});
