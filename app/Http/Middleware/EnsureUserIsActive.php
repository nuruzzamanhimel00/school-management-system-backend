<?php

namespace App\Http\Middleware;

use App\Exceptions\DomainException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rejects (and revokes the tokens of) accounts that were deactivated after the token was issued.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->isActive()) {
            $user->tokens()->delete();

            throw new DomainException(__('messages.account_inactive'), 'account_inactive', 403);
        }

        return $next($request);
    }
}
