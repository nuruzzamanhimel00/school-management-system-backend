<?php

namespace App\Enums;

enum CmsMenuLocation: string
{
    case Header = 'header';
    case Footer = 'footer';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}
