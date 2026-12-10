<?php

namespace App\Enums;

enum ResultStatus: string
{
    case Draft = 'draft';
    case Approved = 'approved';
    case Published = 'published';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}
