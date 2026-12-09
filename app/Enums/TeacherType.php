<?php

namespace App\Enums;

enum TeacherType: string
{
    case FullTime = 'full_time';
    case PartTime = 'part_time';
    case Contractual = 'contractual';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}
