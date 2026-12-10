<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;
use Illuminate\Http\Request;

/**
 * Reads the visitor's address from X-Forwarded-For, but only from the proxies in config/security.php.
 */
class TrustProxies extends Middleware
{
    /**
     * Not X-Forwarded-Host: nothing needs it, and a forwarded one could be used to forge links.
     *
     * @var int
     */
    protected $headers = Request::HEADER_X_FORWARDED_FOR |
        Request::HEADER_X_FORWARDED_PORT |
        Request::HEADER_X_FORWARDED_PROTO;

    /**
     * Read per request, so it works with cached configuration.
     *
     * @return array<int, string>|null
     */
    protected function proxies(): ?array
    {
        /** @var list<string> $proxies */
        $proxies = config('security.trusted_proxies', []);

        return $proxies === [] ? null : $proxies;
    }
}
