<?php

namespace App\Enums;

enum SchoolEventCategory: string
{
    case Sports = 'sports';
    case Cultural = 'cultural';
    case Educational = 'educational';
    case Other = 'other';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}
