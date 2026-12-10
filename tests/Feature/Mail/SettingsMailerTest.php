<?php

use App\Enums\SystemRole;
use App\Mail\GenericMail;
use App\Notifications\ResetPasswordNotification;
use App\Services\Mail\EmailService;
use App\Services\Mail\SettingsMailer;
use App\Support\SettingsRepository;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;

/**
 * @param  array<string, string>  $values
 */
function saveMailSettings(array $values): void
{
    app(SettingsRepository::class)->setMany('mail', $values);
}

function settingsTransport(): EsmtpTransport
{
    $transport = Mail::mailer(app(SettingsMailer::class)->name())->getSymfonyTransport();
    expect($transport)->toBeInstanceOf(EsmtpTransport::class);

    return $transport;
}

it('keeps the .env mailer while no host is saved', function (): void {
    saveMailSettings(['from_address' => 'office@school.test']);

    expect(app(SettingsMailer::class)->name())->toBeNull()
        ->and(config('mail.mailers.settings'))->toBeNull();
});

it('builds the SMTP mailer from the settings and follows a later change', function (): void {
    saveMailSettings(['host' => 'smtp.one.test', 'port' => '587', 'username' => 'office', 'password' => 's3cret', 'encryption' => 'tls', 'from_address' => 'office@school.test', 'from_name' => 'The Office']);

    $first = settingsTransport();
    expect($first->getStream()->getHost())->toBe('smtp.one.test')
        ->and($first->getStream()->getPort())->toBe(587)
        ->and($first->getUsername())->toBe('office')
        ->and($first->getPassword())->toBe('s3cret')
        ->and($first->isTlsRequired())->toBeTrue()
        ->and(config('mail.mailers.settings.from'))->toBe(['address' => 'office@school.test', 'name' => 'The Office']);

    // The same process, as in a queue worker.
    saveMailSettings(['host' => 'smtp.two.test', 'port' => '465', 'encryption' => 'ssl']);

    $second = settingsTransport();
    expect($second->getStream()->getHost())->toBe('smtp.two.test')
        ->and($second->getStream()->isTLS())->toBeTrue();

    saveMailSettings(['port' => '25', 'encryption' => 'none']);
    expect(settingsTransport()->isAutoTls())->toBeFalse();
});

it('sends logged e-mails and the password reset through the saved server', function (): void {
    saveMailSettings(['host' => 'smtp.school.test']);
    Mail::fake();
    Bus::fake();

    $emails = app(EmailService::class);
    $emails->deliver($emails->queue('generic', 'a@school.test', 'A', 'en', ['subject' => 'Hi', 'body' => 'Text']));

    Mail::assertSent(GenericMail::class, fn (GenericMail $mail): bool => $mail->mailer === SettingsMailer::NAME);

    $user = userWithRole(SystemRole::Admin);
    expect((new ResetPasswordNotification('token'))->toMail($user)->mailer)->toBe(SettingsMailer::NAME);
});
