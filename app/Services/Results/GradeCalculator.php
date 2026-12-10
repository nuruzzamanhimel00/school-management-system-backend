<?php

namespace App\Services\Results;

use App\Enums\ResultOutcome;
use App\Models\GradeRange;
use App\Models\GradeScale;
use InvalidArgumentException;

/**
 * The grading rules of docs/api-spec.md §3D.5. Pure: no database, no clock. Every number is an integer in
 * hundredths (marks, percentages and grade points), so nothing is ever lost to floating point.
 *
 * @phpstan-type Band array{grade: string, min: int, point: int}
 * @phpstan-type Paper array{point: int, is_pass: bool, is_absent: bool, is_fourth: bool}
 */
final class GradeCalculator
{
    /** @var non-empty-list<Band> highest minimum first */
    private array $bands;

    /**
     * @param  list<Band>  $bands  min = lowest percentage of the band, point = its grade point (both in hundredths)
     * @param  int  $threshold  the fourth subject only adds the points above this (in hundredths)
     */
    public function __construct(array $bands, private readonly int $threshold)
    {
        if ($bands === []) {
            throw new InvalidArgumentException('A grade scale needs at least one range.');
        }

        usort($bands, fn (array $a, array $b): int => $b['min'] <=> $a['min']);
        $this->bands = $bands;
    }

    public static function fromScale(GradeScale $scale): self
    {
        $bands = array_values($scale->ranges->map(fn (GradeRange $range): array => [
            'grade' => $range->grade,
            'min' => self::hundredths($range->min_percent),
            'point' => self::hundredths($range->grade_point),
        ])->all());

        return new self($bands, self::hundredths($scale->optional_subject_threshold_point));
    }

    public static function hundredths(string|float|int|null $value): int
    {
        return (int) round(((float) $value) * 100);
    }

    public static function decimal(int $hundredths): string
    {
        return number_format($hundredths / 100, 2, '.', '');
    }

    /**
     * total / full × 100, truncated (never rounded up) to 2 decimals.
     */
    public static function percent(int $total, int $full): int
    {
        return $full <= 0 ? 0 : intdiv($total * 10000, $full);
    }

    /**
     * Grade of one paper.
     *
     * @return array{total: int, grade: string, point: int, is_pass: bool}
     */
    public function paper(int $total, int $full, int $pass, bool $absent): array
    {
        if ($absent) {
            return ['total' => 0, 'grade' => $this->failGrade(), 'point' => 0, 'is_pass' => false];
        }

        if ($total < $pass) {
            return ['total' => $total, 'grade' => $this->failGrade(), 'point' => 0, 'is_pass' => false];
        }

        $band = $this->bandForPercent(self::percent($total, $full));

        // A passed paper never ends up with a failing grade (pass marks may be below the lowest passing band).
        if ($band['point'] === 0) {
            $band = $this->lowestPassing() ?? $band;
        }

        return ['total' => $total, 'grade' => $band['grade'], 'point' => $band['point'], 'is_pass' => true];
    }

    /**
     * The whole exam of one student: GPA, overall grade and outcome.
     *
     * @param  list<Paper>  $papers
     * @return array{gpa: int, grade: string, outcome: ResultOutcome, failed: int}
     */
    public function overall(array $papers): array
    {
        $compulsory = array_values(array_filter($papers, fn (array $p): bool => ! $p['is_fourth']));
        $optional = array_values(array_filter($papers, fn (array $p): bool => $p['is_fourth']));

        // An exam holding only the fourth subject (e.g. a class test) grades it like any other paper.
        if ($compulsory === []) {
            [$compulsory, $optional] = [$optional, []];
        }

        $failed = count(array_filter($compulsory, fn (array $p): bool => ! $p['is_pass']));
        $everyPaperMissed = $papers !== [] && array_filter($papers, fn (array $p): bool => ! $p['is_absent']) === [];

        if ($everyPaperMissed) {
            return ['gpa' => 0, 'grade' => $this->failGrade(), 'outcome' => ResultOutcome::Absent, 'failed' => $failed];
        }

        if ($compulsory === [] || $failed > 0) {
            return ['gpa' => 0, 'grade' => $this->failGrade(), 'outcome' => ResultOutcome::Fail, 'failed' => $failed];
        }

        $sum = array_sum(array_column($compulsory, 'point'));

        foreach ($optional as $paper) {
            $sum += max(0, $paper['point'] - $this->threshold);
        }

        $count = count($compulsory);
        $gpa = min($this->topPoint(), intdiv(2 * $sum + $count, 2 * $count));

        return ['gpa' => $gpa, 'grade' => $this->gradeForPoint($gpa), 'outcome' => ResultOutcome::Pass, 'failed' => 0];
    }

    /**
     * Competition ranking ("1, 1, 3") by GPA, then total marks. Only pass the students who passed.
     *
     * @param  array<int, array{gpa: int, total: int}>  $students  keyed by any id
     * @return array<int, int> id => position
     */
    public static function rank(array $students): array
    {
        uasort($students, fn (array $a, array $b): int => [$b['gpa'], $b['total']] <=> [$a['gpa'], $a['total']]);

        $positions = [];
        $index = 0;
        $position = 0;
        $previous = null;

        foreach ($students as $id => $student) {
            $index++;
            $score = [$student['gpa'], $student['total']];

            if ($score !== $previous) {
                $position = $index;
                $previous = $score;
            }

            $positions[$id] = $position;
        }

        return $positions;
    }

    /**
     * @return Band
     */
    private function bandForPercent(int $percent): array
    {
        foreach ($this->bands as $band) {
            if ($band['min'] <= $percent) {
                return $band;
            }
        }

        return $this->bands[count($this->bands) - 1];
    }

    private function gradeForPoint(int $gpa): string
    {
        $bands = $this->bands;
        usort($bands, fn (array $a, array $b): int => [$b['point'], $b['min']] <=> [$a['point'], $a['min']]);

        foreach ($bands as $band) {
            if ($band['point'] <= $gpa) {
                return $band['grade'];
            }
        }

        return $this->failGrade();
    }

    private function failGrade(): string
    {
        foreach (array_reverse($this->bands) as $band) {
            if ($band['point'] === 0) {
                return $band['grade'];
            }
        }

        return 'F';
    }

    /**
     * @return Band|null
     */
    private function lowestPassing(): ?array
    {
        foreach (array_reverse($this->bands) as $band) {
            if ($band['point'] > 0) {
                return $band;
            }
        }

        return null;
    }

    private function topPoint(): int
    {
        return max(array_column($this->bands, 'point'));
    }
}
