<?php

namespace App\Enums;

enum TransferType: string
{
    case Internal = 'internal';
    case Out = 'out';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}
