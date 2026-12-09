<?php

namespace App\Http\Middleware;

use App\Enums\Locale;
use App\Support\SettingsRepository;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Locale precedence: Accept-Language (en|bn) → user preference → settings default → app default.
 */
class SetLocale
{
    public function __construct(private readonly SettingsRepository $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        $locale = Locale::tryFromHeader($request->header('Accept-Language'))
            ?? $request->user('sanctum')?->preferredLocale()
            ?? Locale::tryFrom((string) $this->settings->get('general', 'default_locale'))
            ?? Locale::English;

        app()->setLocale($locale->value);

        $response = $next($request);
        $response->headers->set('Content-Language', $locale->value);

        return $response;
    }
}
