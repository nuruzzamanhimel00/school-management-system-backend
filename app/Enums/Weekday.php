<?php

namespace App\Enums;

/**
 * Routine days. The integer is stored in `class_routines.day_of_week`; the week starts on Saturday (Bangladesh).
 */
enum Weekday: int
{
    case Saturday = 0;
    case Sunday = 1;
    case Monday = 2;
    case Tuesday = 3;
    case Wednesday = 4;
    case Thursday = 5;
    case Friday = 6;

    public function key(): string
    {
        return strtolower($this->name);
    }

    /**
     * Weekday for a calendar date.
     */
    public static function fromDate(\DateTimeInterface $date): self
    {
        // PHP: 0 = Sunday … 6 = Saturday  →  ours: 0 = Saturday … 6 = Friday.
        return self::from(((int) $date->format('w') + 1) % 7);
    }

    /**
     * @return list<int>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): int => $case->value, self::cases());
    }
}
