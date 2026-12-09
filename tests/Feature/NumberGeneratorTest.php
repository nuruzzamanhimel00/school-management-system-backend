<?php

use App\Models\NumberSequence;
use App\Support\NumberGenerator;

it('counts per key and scope without gaps', function () {
    $numbers = new NumberGenerator;

    expect($numbers->next('teacher', '2030'))->toBe(1)
        ->and($numbers->next('teacher', '2030'))->toBe(2)
        ->and($numbers->next('teacher', '2031'))->toBe(1)
        ->and($numbers->next('student', '2030'))->toBe(1);

    expect(NumberSequence::query()->count())->toBe(3);
});

it('formats numbers with prefix, scope and padding', function () {
    $numbers = new NumberGenerator;

    expect($numbers->format('teacher', 'TCH', '2030'))->toBe('TCH-2030-0001')
        ->and($numbers->format('teacher', 'TCH', '2030', 6))->toBe('TCH-2030-000002')
        ->and($numbers->format('receipt', 'RCT'))->toBe('RCT-0001');
});
