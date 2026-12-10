<?php

use App\Enums\DiscountCalc;
use App\Enums\FineCalc;
use App\Services\Fees\FeeCalculator;
use Illuminate\Support\Carbon;

it('counts whole days after the grace period', function (string $asOf, int $expected) {
    expect(FeeCalculator::daysLate(Carbon::parse('2030-06-10'), Carbon::parse($asOf), 2))->toBe($expected);
})->with([
    'before due' => ['2030-06-01', 0],
    'within grace' => ['2030-06-12', 0],
    'first late day' => ['2030-06-13 23:59:00', 1],
    'a week later' => ['2030-06-19', 7],
]);

it('charges per day or once, capped at the maximum', function () {
    expect(FeeCalculator::fine(FineCalc::PerDay, 2000, null, 3))->toBe(6000)
        ->and(FeeCalculator::fine(FineCalc::PerDay, 2000, 5000, 3))->toBe(5000)
        ->and(FeeCalculator::fine(FineCalc::Fixed, 2000, null, 30))->toBe(2000)
        ->and(FeeCalculator::fine(FineCalc::Fixed, 2000, null, 0))->toBe(0);
});

it('adds percent and fixed discounts and never exceeds the amount', function () {
    expect(FeeCalculator::discount(100000, [[DiscountCalc::Percent, 2500]]))->toBe(25000)
        ->and(FeeCalculator::discount(100000, [[DiscountCalc::Percent, 2500], [DiscountCalc::Fixed, 10000]]))->toBe(35000)
        ->and(FeeCalculator::discount(100000, [[DiscountCalc::Percent, 10000], [DiscountCalc::Fixed, 10000]]))->toBe(100000)
        ->and(FeeCalculator::discount(99999, [[DiscountCalc::Percent, 3333]]))->toBe(33330);
});
