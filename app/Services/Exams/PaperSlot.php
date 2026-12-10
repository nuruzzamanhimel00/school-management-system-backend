<?php

namespace App\Services\Exams;

/**
 * When a paper (or an invigilation duty) occupies time. A date without a start time means "some time that day".
 */
class PaperSlot
{
    public function __construct(
        public readonly string $date,
        public readonly ?int $start = null,
        public readonly int $minutes = 0,
    ) {}

    public static function of(?string $date, ?string $startTime, ?int $durationMinutes): ?self
    {
        if ($date === null || $date === '') {
            return null;
        }

        $start = null;

        if ($startTime !== null && $startTime !== '') {
            [$hours, $minutes] = array_map(intval(...), explode(':', $startTime));
            $start = $hours * 60 + $minutes;
        }

        return new self(substr($date, 0, 10), $start, (int) $durationMinutes);
    }

    public function hasTime(): bool
    {
        return $this->start !== null;
    }

    /**
     * Same day and intersecting times. Without a duration a paper occupies its starting minute; without a start
     * time the whole day is taken.
     */
    public function overlaps(self $other): bool
    {
        if ($this->date !== $other->date) {
            return false;
        }

        if ($this->start === null || $other->start === null) {
            return true;
        }

        return $this->start < $other->start + max($other->minutes, 1) && $other->start < $this->start + max($this->minutes, 1);
    }

    public function sameAs(self $other): bool
    {
        return $this->date === $other->date && $this->start === $other->start && $this->minutes === $other->minutes;
    }
}
