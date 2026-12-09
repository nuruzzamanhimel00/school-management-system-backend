<?php

namespace App\Enums;

enum Locale: string
{
    case English = 'en';
    case Bangla = 'bn';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }

    public static function tryFromHeader(?string $header): ?self
    {
        if ($header === null || $header === '') {
            return null;
        }

        foreach (explode(',', $header) as $part) {
            $code = strtolower(substr(trim(explode(';', $part)[0]), 0, 2));

            if (($locale = self::tryFrom($code)) !== null) {
                return $locale;
            }
        }

        return null;
    }
}
