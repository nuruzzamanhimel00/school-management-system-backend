<?php

namespace App\Enums;

enum HolidayType: string
{
    case Public = 'public';
    case Institution = 'institution';
    case Exam = 'exam';
    case Other = 'other';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}
