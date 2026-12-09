<?php

namespace App\Enums;

enum ClassStage: string
{
    case School = 'school';
    case College = 'college';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}
