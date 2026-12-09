<?php

namespace App\Support;

/**
 * Clock times travel as "HH:MM" in the API and are stored as "HH:MM:SS" so string comparison orders them correctly.
 */
class TimeValue
{
    public static function normalize(string $time): string
    {
        return strlen($time) === 5 ? $time.':00' : $time;
    }

    public static function short(?string $time): ?string
    {
        return $time === null ? null : substr($time, 0, 5);
    }
}
