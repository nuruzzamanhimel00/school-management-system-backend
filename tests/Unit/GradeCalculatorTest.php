<?php

use App\Enums\ResultOutcome;
use App\Services\Results\GradeCalculator;

/** The standard Bangladesh GPA scale, in hundredths. */
function bdCalculator(int $threshold = 200): GradeCalculator
{
    return new GradeCalculator([
        ['grade' => 'A+', 'min' => 8000, 'point' => 500],
        ['grade' => 'A', 'min' => 7000, 'point' => 400],
        ['grade' => 'A-', 'min' => 6000, 'point' => 350],
        ['grade' => 'B', 'min' => 5000, 'point' => 300],
        ['grade' => 'C', 'min' => 4000, 'point' => 200],
        ['grade' => 'D', 'min' => 3300, 'point' => 100],
        ['grade' => 'F', 'min' => 0, 'point' => 0],
    ], $threshold);
}

/**
 * @return array{point: int, is_pass: bool, is_absent: bool, is_fourth: bool}
 */
function gradedPaper(int $point, bool $fourth = false, bool $absent = false): array
{
    return ['point' => $point, 'is_pass' => $point > 0, 'is_absent' => $absent, 'is_fourth' => $fourth];
}

it('grades every band at its boundaries', function (int $marks, string $grade, int $point) {
    $result = bdCalculator()->paper($marks, 10000, 3300, false);

    expect($result['grade'])->toBe($grade)->and($result['point'])->toBe($point);
})->with([
    [10000, 'A+', 500], [8000, 'A+', 500], [7999, 'A', 400], [7000, 'A', 400], [6999, 'A-', 350], [6000, 'A-', 350],
    [5999, 'B', 300], [5000, 'B', 300], [4999, 'C', 200], [4000, 'C', 200], [3999, 'D', 100], [3300, 'D', 100],
    [3299, 'F', 0], [0, 'F', 0],
]);

it('truncates the percentage instead of rounding it up', function () {
    // 79.995 out of 100 would round to 80 and wrongly give A+.
    expect(GradeCalculator::percent(11999, 15000))->toBe(7999)
        ->and(bdCalculator()->paper(11999, 15000, 4950, false)['grade'])->toBe('A');
});

it('fails a paper below its pass marks whatever the percentage says', function () {
    expect(bdCalculator()->paper(4500, 10000, 5000, false))->toMatchArray(['grade' => 'F', 'point' => 0, 'is_pass' => false]);
});

it('gives a passed paper at least the lowest passing grade', function () {
    expect(bdCalculator()->paper(3000, 10000, 3000, false))->toMatchArray(['grade' => 'D', 'point' => 100, 'is_pass' => true]);
});

it('scores an absent paper as zero', function () {
    expect(bdCalculator()->paper(0, 10000, 3300, true))->toMatchArray(['total' => 0, 'grade' => 'F', 'is_pass' => false]);
});

it('averages the compulsory points and rounds to two decimals', function () {
    $result = bdCalculator()->overall([gradedPaper(500), gradedPaper(400), gradedPaper(350)]);

    expect($result['gpa'])->toBe(417)->and($result['grade'])->toBe('A')->and($result['outcome'])->toBe(ResultOutcome::Pass);
});

it('adds only the fourth subject points above the threshold', function () {
    // (4 + 4 + (5 - 2)) / 2 = 5.5 → capped at 5.00
    expect(bdCalculator()->overall([gradedPaper(400), gradedPaper(400), gradedPaper(500, fourth: true)])['gpa'])->toBe(500);
    // (4 + 3 + (3 - 2)) / 2 = 4.00
    expect(bdCalculator()->overall([gradedPaper(400), gradedPaper(300), gradedPaper(300, fourth: true)])['gpa'])->toBe(400);
    // A fourth subject at or below the threshold adds nothing.
    expect(bdCalculator()->overall([gradedPaper(400), gradedPaper(300), gradedPaper(100, fourth: true)])['gpa'])->toBe(350);
});

it('does not fail a student for the fourth subject', function () {
    $result = bdCalculator()->overall([gradedPaper(300), gradedPaper(0, fourth: true)]);

    expect($result)->toMatchArray(['gpa' => 300, 'grade' => 'B', 'failed' => 0])->and($result['outcome'])->toBe(ResultOutcome::Pass);
});

it('gives 0.00 and F when any compulsory paper is failed or missed', function () {
    $failed = bdCalculator()->overall([gradedPaper(500), gradedPaper(0), gradedPaper(0, absent: true), gradedPaper(500, fourth: true)]);

    expect($failed)->toMatchArray(['gpa' => 0, 'grade' => 'F', 'failed' => 2])->and($failed['outcome'])->toBe(ResultOutcome::Fail);
});

it('marks a student who missed every paper as absent', function () {
    $result = bdCalculator()->overall([gradedPaper(0, absent: true), gradedPaper(0, fourth: true, absent: true)]);

    expect($result['outcome'])->toBe(ResultOutcome::Absent)->and($result['gpa'])->toBe(0);
});

it('grades an exam that holds only the fourth subject like a normal paper', function () {
    expect(bdCalculator()->overall([gradedPaper(400, fourth: true)]))->toMatchArray(['gpa' => 400, 'grade' => 'A']);
});

it('derives the overall grade from the GPA', function (array $points, string $grade) {
    expect(bdCalculator()->overall(array_map(fn (int $p): array => gradedPaper($p), $points))['grade'])->toBe($grade);
})->with([
    [[500, 500], 'A+'], [[500, 400], 'A'], [[400, 350], 'A-'], [[350, 300], 'B'], [[300, 200], 'C'], [[200, 100], 'D'],
    [[100, 100], 'D'],
]);

it('shares positions on ties and skips the next ones', function () {
    $positions = GradeCalculator::rank([
        10 => ['gpa' => 500, 'total' => 17000],
        11 => ['gpa' => 500, 'total' => 18000],
        12 => ['gpa' => 500, 'total' => 17000],
        13 => ['gpa' => 400, 'total' => 19000],
    ]);

    expect($positions[11])->toBe(1)->and($positions[10])->toBe(2)->and($positions[12])->toBe(2)->and($positions[13])->toBe(4);
});
