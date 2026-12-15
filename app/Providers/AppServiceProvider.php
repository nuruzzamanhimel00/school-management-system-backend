<?php

namespace App\Providers;

use App\Models\User;
use App\Support\SchoolPreferences;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View as BladeView;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureAuthorization();
        $this->configureRateLimiting();
        $this->configureTimezone();
        $this->configureMailViews();
    }

    /**
     * Expose the active Mail\Message to Markdown mail layout components so every e-mail template can embed
     * the institution logo uploaded in Settings as an inline attachment.
     */
    protected function configureMailViews(): void
    {
        View::composer(['mail.*', 'notifications::email'], function (BladeView $view): void {
            $message = $view->getData()['message'] ?? null;

            View::share('__mailMessage', $message instanceof Message ? $message : null);
        });
    }

    /**
     * The school's time zone (settings) rules every request, command and queued job. A queue worker lives long,
     * so it reads the setting again before each job.
     */
    protected function configureTimezone(): void
    {
        $apply = function (): void {
            try {
                $this->app->make(SchoolPreferences::class)->applyTimezone();
            } catch (Throwable) {
                // No database or settings table yet (installation, first migration): keep APP_TIMEZONE.
            }
        };

        $apply();
        Queue::before($apply);
    }

    /**
     * Super Admin passes every permission check; everyone else is governed by Spatie permissions.
     */
    protected function configureAuthorization(): void
    {
        Gate::before(fn (User $user): ?bool => $user->isSuperAdmin() ? true : null);
    }

    /**
     * Throttles from docs/api-spec.md §1.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(120)->by($request->user()?->getAuthIdentifier() ?: $request->ip()));

        // Per account and address; per address, so one machine cannot spray many accounts; and per account alone,
        // so changing address does not give more guesses.
        RateLimiter::for('login', fn (Request $request): array => [
            Limit::perMinute(5)->by($this->throttleName($request, 'login').'|'.$request->ip()),
            Limit::perMinute((int) config('security.limits.login_per_ip_per_minute'))->by('login-ip|'.$request->ip()),
            Limit::perMinutes(15, (int) config('security.limits.login_per_account_per_15_minutes'))->by('login-name|'.$this->throttleName($request, 'login')),
        ]);

        // The public website (no sign-in): reads and writes are limited per visitor address.
        RateLimiter::for('public', fn (Request $request): Limit => Limit::perMinute((int) config('security.limits.public_read_per_minute'))->by('public|'.$request->ip()));

        RateLimiter::for('public-write', fn (Request $request): array => [
            Limit::perMinute(5)->by('public-write|'.$request->ip()),
            Limit::perDay((int) config('security.limits.public_write_per_day'))->by('public-write-day|'.$request->ip()),
        ]);

        RateLimiter::for('password-reset', fn (Request $request): array => [
            Limit::perMinute(3)->by($this->throttleName($request, 'email').'|'.$request->ip()),
            Limit::perMinute((int) config('security.limits.password_reset_per_ip_per_minute'))->by('password-reset-ip|'.$request->ip()),
        ]);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * The typed login or e-mail as a throttle key. Accents and letter case are ignored, as the database ignores
     * them when it looks the account up. Throttling runs before validation, so the input may not be a string.
     */
    private function throttleName(Request $request, string $field): string
    {
        $value = $request->input($field);

        return is_string($value) ? Str::lower(Str::ascii($value)) : '';
    }
}
