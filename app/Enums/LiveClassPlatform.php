<?php

namespace App\Enums;

/** Where the class is held; the URL is typed in by hand (no API integration). */
enum LiveClassPlatform: string
{
    case Zoom = 'zoom';
    case GoogleMeet = 'google_meet';
    case Other = 'other';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}
