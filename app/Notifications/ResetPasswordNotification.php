<?php

namespace App\Notifications;

use App\Models\User;
use App\Services\Mail\SettingsMailer;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Queue\SerializesModels;

/**
 * Queued reset-password mail whose link points at the Next.js app (FRONTEND_URL).
 */
class ResetPasswordNotification extends ResetPassword implements ShouldQueue
{
    use SerializesModels;

    public int $tries = 3;

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    /**
     * @param  mixed  $notifiable
     */
    public function toMail($notifiable): MailMessage
    {
        $locale = $notifiable instanceof User ? $notifiable->preferredLocale()->value : 'en';

        $url = rtrim((string) config('app.frontend_url'), '/')
            .'/'.$locale.'/reset-password?'.http_build_query([
                'token' => $this->token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ]);

        $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        // Resolved here, in the worker, so the settings screen's SMTP server applies.
        return (new MailMessage)
            ->mailer(app(SettingsMailer::class)->name())
            ->subject(__('messages.reset_password.subject'))
            ->line(__('messages.reset_password.intro'))
            ->action(__('messages.reset_password.action'), $url)
            ->line(__('messages.reset_password.expires', ['count' => $minutes]))
            ->line(__('messages.reset_password.ignore'));
    }
}
