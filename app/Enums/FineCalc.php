<?php

namespace App\Enums;

enum FineCalc: string
{
    case PerDay = 'per_day';
    case Fixed = 'fixed';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}
