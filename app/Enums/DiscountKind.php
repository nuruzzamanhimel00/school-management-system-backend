<?php

namespace App\Enums;

enum DiscountKind: string
{
    case Discount = 'discount';
    case Scholarship = 'scholarship';
    case Waiver = 'waiver';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}
