<?php

namespace App\Http\Middleware;

use App\Exceptions\DomainException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `panel:admin` — only users whose panel matches may use the route group. An account that still has a password
 * set by someone else may use only `/auth/*` (which has no panel guard) until it chooses its own.
 */
class EnsurePanel
{
    public function handle(Request $request, Closure $next, string $panel): Response
    {
        $user = $request->user();

        if ($user === null || $user->panel()?->value !== $panel) {
            throw new DomainException(__('messages.wrong_panel'), 'wrong_panel', 403);
        }

        if ($user->must_change_password) {
            throw new DomainException(__('messages.password_change_required'), 'password_change_required', 403);
        }

        return $next($request);
    }
}
