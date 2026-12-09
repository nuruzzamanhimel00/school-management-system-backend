<?php

namespace App\Enums;

enum SubjectType: string
{
    case Theory = 'theory';
    case Practical = 'practical';
    case TheoryPractical = 'theory_practical';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}
