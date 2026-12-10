<?php

namespace App\Support;

/**
 * Money is stored as decimal(12,2) and handled as whole paisa while calculating, so no float drift.
 */
class Money
{
    public static function toCents(string|int|float|null $amount): int
    {
        return (int) round(((float) ($amount ?? 0)) * 100);
    }

    public static function fromCents(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
