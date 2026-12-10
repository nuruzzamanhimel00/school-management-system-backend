<?php

namespace App\Http\Requests\Results;

use App\Services\Results\GradeCalculator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class GradeScaleRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('grade_scales', 'name')->ignore($this->route('id'))],
            'is_default' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'optional_subject_threshold_point' => ['required', 'numeric', 'min:0', 'max:9.99'],
            'ranges' => ['required', 'array', 'min:2', 'max:20'],
            'ranges.*.grade' => ['required', 'string', 'max:4'],
            'ranges.*.min_percent' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'ranges.*.max_percent' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'ranges.*.grade_point' => ['required', 'numeric', 'min:0', 'max:9.99', 'decimal:0,2'],
            'ranges.*.remark' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * The ranges as a whole: 0 to 100 without overlaps or holes.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $ranges = array_map(fn (array $r): array => [
                'grade' => mb_strtolower(trim((string) $r['grade'])),
                'min' => GradeCalculator::hundredths($r['min_percent']),
                'max' => GradeCalculator::hundredths($r['max_percent']),
                'point' => GradeCalculator::hundredths($r['grade_point']),
            ], array_values((array) $this->input('ranges')));

            $problem = $this->problem($ranges);

            if ($problem !== null) {
                $validator->errors()->add('ranges', __("results.ranges.$problem"));
            }
        }];
    }

    /**
     * @param  list<array{grade: string, min: int, max: int, point: int}>  $ranges
     */
    private function problem(array $ranges): ?string
    {
        if (count(array_unique(array_column($ranges, 'grade'))) !== count($ranges)) {
            return 'duplicate_grade';
        }

        foreach ($ranges as $range) {
            if ($range['min'] > $range['max']) {
                return 'order';
            }
        }

        usort($ranges, fn (array $a, array $b): int => $a['min'] <=> $b['min']);

        if ($ranges[0]['min'] !== 0) {
            return 'start';
        }

        if ($ranges[count($ranges) - 1]['max'] !== 10000) {
            return 'end';
        }

        for ($i = 1; $i < count($ranges); $i++) {
            $step = $ranges[$i]['min'] - $ranges[$i - 1]['max'];

            if ($step <= 0) {
                return 'overlap';
            }

            if ($step > 1) {
                return 'gap';
            }

            if ($ranges[$i]['point'] < $ranges[$i - 1]['point']) {
                return 'monotonic';
            }
        }

        $points = array_column($ranges, 'point');

        return min($points) !== 0 || max($points) === 0 ? 'points' : null;
    }
}
