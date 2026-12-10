<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted proxies
    |--------------------------------------------------------------------------
    |
    | Comma separated addresses (or CIDR ranges) allowed to say who the visitor is
    | through X-Forwarded-For: the Next.js server, and any reverse proxy between it
    | and PHP. Empty: the header is ignored and the connecting address is used.
    |
    */

    'trusted_proxies' => array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', ''))))),

    /*
    |--------------------------------------------------------------------------
    | Rate limits for unauthenticated routes
    |--------------------------------------------------------------------------
    |
    | Per visitor address, except `login_per_account_per_15_minutes`. `public_read_per_minute` also has to carry the website
    | server's own cached reads, which all arrive from one address.
    |
    */

    'limits' => [
        'login_per_ip_per_minute' => (int) env('LIMIT_LOGIN_PER_IP', 100),
        'login_per_account_per_15_minutes' => (int) env('LIMIT_LOGIN_PER_ACCOUNT', 20),
        'password_reset_per_ip_per_minute' => (int) env('LIMIT_PASSWORD_RESET_PER_IP', 20),
        'public_read_per_minute' => (int) env('LIMIT_PUBLIC_READ', 300),
        'public_write_per_day' => (int) env('LIMIT_PUBLIC_WRITE_PER_DAY', 200),
    ],

];
