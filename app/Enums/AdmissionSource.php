<?php

namespace App\Enums;

enum AdmissionSource: string
{
    case Online = 'online';
    case Offline = 'offline';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}
