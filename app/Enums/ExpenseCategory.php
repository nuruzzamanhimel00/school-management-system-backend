<?php

namespace App\Enums;

enum ExpenseCategory: string
{
    case Salary = 'salary';
    case Utilities = 'utilities';
    case Maintenance = 'maintenance';
    case Supplies = 'supplies';
    case Events = 'events';
    case Transport = 'transport';
    case Other = 'other';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}
