<?php

namespace App\Services\Mail;

use App\Support\SettingsRepository;
use Illuminate\Support\Facades\Mail;

/**
 * The SMTP server entered on the settings screen (spec §1 "Email Configuration"). Read again before every
 * message, so a long-running queue worker follows a change without a restart.
 */
class SettingsMailer
{
    public const NAME = 'settings';

    public function __construct(private readonly SettingsRepository $settings) {}

    /**
     * The mailer to send with: `settings` once a host is saved, otherwise null (the .env default).
     */
    public function name(): ?string
    {
        $host = trim($this->value('host'));

        if ($host === '') {
            return null;
        }

        $config = $this->config($host);

        if (config('mail.mailers.'.self::NAME) !== $config) {
            config(['mail.mailers.'.self::NAME => $config]);
            Mail::purge(self::NAME);
        }

        return self::NAME;
    }

    /**
     * @return array<string, mixed>
     */
    private function config(string $host): array
    {
        $port = (int) $this->value('port') ?: 587;
        $encryption = $this->value('encryption');

        $config = [
            'transport' => 'smtp',
            // Implicit TLS for "ssl" and on port 465, otherwise STARTTLS.
            'scheme' => $encryption === 'ssl' || ($encryption !== 'none' && $port === 465) ? 'smtps' : 'smtp',
            'host' => $host,
            'port' => $port,
            'username' => $this->value('username') ?: null,
            'password' => $this->value('password') ?: null,
            'timeout' => 30,
            'local_domain' => config('mail.mailers.smtp.local_domain'),
            'from' => [
                'address' => $this->value('from_address') ?: config('mail.from.address'),
                'name' => $this->value('from_name') ?: config('mail.from.name'),
            ],
        ];

        if ($encryption === 'tls') {
            // Never send the password in clear text when TLS was chosen.
            $config['require_tls'] = true;
        }

        if ($encryption === 'none') {
            $config['auto_tls'] = false;
        }

        return $config;
    }

    private function value(string $key): string
    {
        return (string) $this->settings->get('mail', $key);
    }
}
