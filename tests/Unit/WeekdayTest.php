<?php

use App\Enums\Weekday;
use App\Support\TimeValue;
use Illuminate\Support\Carbon;

it('maps calendar dates to the Saturday-first weekday numbers', function (string $date, Weekday $expected) {
    expect(Weekday::fromDate(Carbon::parse($date)))->toBe($expected);
})->with([
    ['2030-01-05', Weekday::Saturday],
    ['2030-01-06', Weekday::Sunday],
    ['2030-01-07', Weekday::Monday],
    ['2030-01-08', Weekday::Tuesday],
    ['2030-01-09', Weekday::Wednesday],
    ['2030-01-10', Weekday::Thursday],
    ['2030-01-11', Weekday::Friday],
]);

it('uses lowercase keys and lists all seven values', function () {
    expect(Weekday::Friday->key())->toBe('friday')->and(Weekday::values())->toBe([0, 1, 2, 3, 4, 5, 6]);
});

it('normalises clock times to HH:MM:SS and back to HH:MM', function () {
    expect(TimeValue::normalize('08:05'))->toBe('08:05:00')
        ->and(TimeValue::normalize('08:05:30'))->toBe('08:05:30')
        ->and(TimeValue::short('08:05:00'))->toBe('08:05')
        ->and(TimeValue::short(null))->toBeNull();
});
