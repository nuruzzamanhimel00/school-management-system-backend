<?php

namespace App\Services\Attendance;

use App\Enums\AttendanceStatus;

/**
 * The attendance percentage rule used everywhere (reports, panels, e-mails): present and late days count
 * fully, half-days count 0.5, absent days count 0, and approved-leave days are left out of the total.
 */
final class AttendanceCalculator
{
    /**
     * @param  iterable<string>  $statuses  AttendanceStatus values
     * @return array{present: int, absent: int, late: int, half_day: int, leave: int}
     */
    public static function counts(iterable $statuses): array
    {
        $counts = array_fill_keys(AttendanceStatus::values(), 0);

        foreach ($statuses as $status) {
            if (isset($counts[$status])) {
                $counts[$status]++;
            }
        }

        /** @var array{present: int, absent: int, late: int, half_day: int, leave: int} $counts */
        return $counts;
    }

    /**
     * @param  array<string, int>  $counts
     */
    public static function percentage(array $counts): float
    {
        $total = array_sum($counts) - ($counts['leave'] ?? 0);

        if ($total <= 0) {
            return 0.0;
        }

        $attended = ($counts['present'] ?? 0) + ($counts['late'] ?? 0) + 0.5 * ($counts['half_day'] ?? 0);

        return round($attended / $total * 100, 2);
    }
}
