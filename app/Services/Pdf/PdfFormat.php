<?php

namespace App\Services\Pdf;

use App\Support\Money;
use App\Support\SchoolPreferences;
use Illuminate\Support\Carbon;

/**
 * Locale-aware formatting for the PDF views: Bengali digits, names and dates for `bn`, English otherwise.
 * Codes (receipt numbers, student IDs, phone numbers) are printed as stored and never pass through here.
 */
final class PdfFormat
{
    private const BN_DIGITS = ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯'];

    public static function isBn(): bool
    {
        return app()->getLocale() === 'bn';
    }

    /**
     * A number or decimal string with the digits of the current language; "—" when there is none.
     */
    public static function number(string|int|float|null $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return self::isBn() ? strtr((string) $value, self::BN_DIGITS) : (string) $value;
    }

    /**
     * Money in the school's currency, grouped as the panels do it: ৳12,34,567.00 or $1,234,567.00.
     */
    public static function money(string|int|float|null $value): string
    {
        $school = app(SchoolPreferences::class);
        $cents = Money::toCents($value ?? 0);
        $sign = $cents < 0 ? '-' : '';
        $cents = abs($cents);

        $whole = (string) intdiv($cents, 100);
        $head = substr($whole, 0, -3);

        if ($head !== '') {
            $group = $school->usesSouthAsianGrouping() ? '/\B(?=(\d{2})+(?!\d))/' : '/\B(?=(\d{3})+(?!\d))/';
            $whole = preg_replace($group, ',', $head).','.substr($whole, -3);
        }

        return $sign.$school->currencySymbol().self::number($whole.'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT));
    }

    /**
     * "2026-03-05" (or an ISO timestamp) as "5 March 2026" in the current language.
     */
    public static function date(?string $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return self::number(Carbon::parse($value)->translatedFormat('j F Y'));
    }

    /**
     * "2026-03" as "March 2026" in the current language.
     */
    public static function month(?string $value): string
    {
        if ($value === null || preg_match('/^\d{4}-\d{2}$/', $value) !== 1) {
            return '—';
        }

        return self::number(Carbon::parse($value.'-01')->translatedFormat('F Y'));
    }

    /**
     * The `name_bn` of a record for Bengali (when it has one), its `name` otherwise.
     *
     * @param  array<string, mixed>|null  $row
     */
    public static function name(?array $row): string
    {
        if ($row === null) {
            return '—';
        }

        $bn = $row['name_bn'] ?? null;

        return (string) (self::isBn() && is_string($bn) && $bn !== '' ? $bn : ($row['name'] ?? '—'));
    }
}
