<?php

namespace App\Enums;

enum CalendarEventType: string
{
    case Event = 'event';
    case Exam = 'exam';
    case Holiday = 'holiday';
    case Other = 'other';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}
