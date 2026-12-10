<?php

namespace App\Enums;

enum ResultOutcome: string
{
    case Pass = 'pass';
    case Fail = 'fail';
    case Absent = 'absent';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}
