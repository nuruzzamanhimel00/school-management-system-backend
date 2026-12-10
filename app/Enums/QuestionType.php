<?php

namespace App\Enums;

/** Question bank item kinds (spec §16). */
enum QuestionType: string
{
    case Mcq = 'mcq';
    case Short = 'short';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}
