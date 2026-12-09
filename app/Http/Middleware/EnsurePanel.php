<?php

namespace App\Http\Middleware;

use App\Exceptions\DomainException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `panel:admin` — only users whose panel matches may use the route group.
 */
class EnsurePanel
{
    public function handle(Request $request, Closure $next, string $panel): Response
    {
        $user = $request->user();

        if ($user === null || $user->panel()?->value !== $panel) {
            throw new DomainException(__('messages.wrong_panel'), 'wrong_panel', 403);
        }

        return $next($request);
    }
}
