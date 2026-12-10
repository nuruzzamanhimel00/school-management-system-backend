<?php

namespace App\Enums;

enum NoticeAudience: string
{
    case All = 'all';
    case Students = 'students';
    case Teachers = 'teachers';
    case Guardians = 'guardians';
    case ByClass = 'class';
    case BySection = 'section';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}
