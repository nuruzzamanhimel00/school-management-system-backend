<?php

namespace App\Support;

use Illuminate\Http\Request;

class Pagination
{
    public const DEFAULT = 20;

    public const MAX = 100;

    public static function perPage(Request $request): int
    {
        return max(1, min(self::MAX, $request->integer('per_page', self::DEFAULT)));
    }
}
