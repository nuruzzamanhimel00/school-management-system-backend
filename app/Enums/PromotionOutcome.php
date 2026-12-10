<?php

namespace App\Enums;

enum PromotionOutcome: string
{
    case Promoted = 'promoted';
    case Repeated = 'repeated';
    case Graduated = 'graduated';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}
