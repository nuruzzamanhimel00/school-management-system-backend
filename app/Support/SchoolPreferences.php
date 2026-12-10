<?php

namespace App\Support;

use App\Enums\Weekday;
use DateTimeZone;

/**
 * The school-wide preferences saved in settings, as the rest of the application uses them: time zone, currency,
 * weekly working days and the default period length.
 */
class SchoolPreferences
{
    private const CURRENCY_SYMBOLS = ['BDT' => '৳', 'INR' => '₹', 'USD' => '$', 'EUR' => '€', 'GBP' => '£'];

    /** Currencies written with lakh/crore grouping (12,34,567). */
    private const SOUTH_ASIAN_CURRENCIES = ['BDT', 'INR', 'PKR', 'NPR'];

    public function __construct(private readonly SettingsRepository $settings) {}

    public function timezone(): string
    {
        $timezone = (string) $this->settings->get('general', 'timezone');

        return in_array($timezone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)
            ? $timezone
            : (string) config('app.timezone');
    }

    /**
     * Make the school's time zone the application's: dates are read, stored and sent to clients in it.
     */
    public function applyTimezone(): void
    {
        $timezone = $this->timezone();

        config(['app.timezone' => $timezone]);
        date_default_timezone_set($timezone);
    }

    public function currency(): string
    {
        return (string) $this->settings->get('general', 'currency');
    }

    /**
     * The sign written in front of an amount; currencies without one use their code and a space.
     */
    public function currencySymbol(): string
    {
        return self::CURRENCY_SYMBOLS[$this->currency()] ?? $this->currency().' ';
    }

    public function usesSouthAsianGrouping(): bool
    {
        return in_array($this->currency(), self::SOUTH_ASIAN_CURRENCIES, true);
    }

    /**
     * A day is a weekly off day if it is listed as weekend, or working days are listed and it is not one of them.
     */
    public function isOffDay(Weekday $day): bool
    {
        $key = substr($day->key(), 0, 3);
        $working = $this->days('working_days');

        return in_array($key, $this->days('weekend_days'), true) || ($working !== [] && ! in_array($key, $working, true));
    }

    /**
     * @return list<int> Weekday values (0 = Saturday … 6 = Friday)
     */
    public function workingDays(): array
    {
        return array_values(array_filter(Weekday::values(), fn (int $day): bool => ! $this->isOffDay(Weekday::from($day))));
    }

    public function periodMinutes(): int
    {
        return (int) $this->settings->get('academic', 'period_minutes');
    }

    /**
     * What clients need to show dates, money and the school week.
     *
     * @return array{timezone: string, currency: string, currency_symbol: string, working_days: list<int>, period_minutes: int}
     */
    public function toArray(): array
    {
        return [
            'timezone' => $this->timezone(),
            'currency' => $this->currency(),
            'currency_symbol' => $this->currencySymbol(),
            'working_days' => $this->workingDays(),
            'period_minutes' => $this->periodMinutes(),
        ];
    }

    /**
     * "sun, Mon" as ['sun', 'mon'].
     *
     * @return list<string>
     */
    public static function parseDays(string $days): array
    {
        return array_values(array_filter(array_map(fn (string $day): string => strtolower(trim($day)), explode(',', $days))));
    }

    /**
     * @return list<string>
     */
    private function days(string $key): array
    {
        return self::parseDays((string) $this->settings->get('academic', $key));
    }
}
