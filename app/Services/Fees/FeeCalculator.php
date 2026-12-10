<?php

namespace App\Services\Fees;

use App\Enums\DiscountCalc;
use App\Enums\FineCalc;
use App\Support\Money;
use Carbon\CarbonInterface;

/**
 * Pure fee arithmetic; every amount is whole paisa (see {@see Money}).
 */
class FeeCalculator
{
    /**
     * Whole days late after the grace period: max(0, as-of − due date − grace days).
     */
    public static function daysLate(CarbonInterface $dueDate, CarbonInterface $asOf, int $graceDays): int
    {
        $days = (int) round($dueDate->copy()->startOfDay()->diffInDays($asOf->copy()->startOfDay(), false));

        return max(0, $days - $graceDays);
    }

    public static function fine(FineCalc $calc, int $amount, ?int $maximum, int $daysLate): int
    {
        if ($daysLate <= 0) {
            return 0;
        }

        $fine = $calc === FineCalc::PerDay ? $amount * $daysLate : $amount;

        return $maximum === null ? $fine : min($fine, $maximum);
    }

    /**
     * All discounts that apply to one amount, never more than the amount itself.
     * A fixed value is in paisa; a percent value is in hundredths of a percent (25% = 2500).
     *
     * @param  array<int, array{0: DiscountCalc, 1: int}>  $discounts
     */
    public static function discount(int $amount, array $discounts): int
    {
        $total = 0;

        foreach ($discounts as [$calc, $value]) {
            $total += $calc === DiscountCalc::Percent ? (int) round($amount * $value / 10000) : $value;
        }

        return max(0, min($amount, $total));
    }
}
