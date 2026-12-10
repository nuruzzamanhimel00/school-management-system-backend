<?php

namespace App\Enums;

enum SalaryAdjustmentType: string
{
    case Bonus = 'bonus';
    case FestivalBonus = 'festival_bonus';
    case Deduction = 'deduction';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}
