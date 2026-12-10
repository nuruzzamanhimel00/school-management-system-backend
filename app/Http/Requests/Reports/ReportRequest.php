<?php

namespace App\Http\Requests\Reports;

use App\Services\Reports\ReportDefinition;
use App\Services\Reports\ReportFilter;
use App\Services\Reports\ReportRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The filters of one report, validated from its definition. The permission is the route's `can:` middleware.
 */
class ReportRequest extends FormRequest
{
    private ?ReportDefinition $definition = null;

    public function definition(): ReportDefinition
    {
        return $this->definition ??= app(ReportRegistry::class)->find((string) $this->route('group'), (string) $this->route('report'))
            ?? abort(404);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $rules = ['format' => ['nullable', Rule::in(['pdf', 'xlsx'])]];

        foreach ($this->definition()->filters as $filter) {
            $rules[$filter->name] = [$filter->required ? 'required' : 'nullable', ...$this->typeRules($filter)];
        }

        if (isset($rules['to'])) {
            $rules['to'][] = 'after_or_equal:from';
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $names = [];

        foreach ($this->definition()->filters as $filter) {
            $names[$filter->name] = __('reports.filters.'.$filter->name);
        }

        return $names;
    }

    /**
     * The chosen filter values (empty ones left out).
     *
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        $names = array_map(fn (ReportFilter $f): string => $f->name, $this->definition()->filters);

        return array_filter(array_intersect_key($this->validated(), array_flip($names)), fn (mixed $v): bool => $v !== null && $v !== '');
    }

    /**
     * @return array<int, mixed>
     */
    private function typeRules(ReportFilter $filter): array
    {
        return match ($filter->type) {
            'session' => ['integer', Rule::exists('academic_sessions', 'id')],
            'class' => ['integer', Rule::exists('school_classes', 'id')],
            'section' => ['integer', Rule::exists('sections', 'id')],
            'exam' => ['integer', Rule::exists('exams', 'id')->whereNull('deleted_at')],
            'date' => ['date_format:Y-m-d'],
            'month' => ['date_format:Y-m'],
            'year' => ['integer', 'between:2000,2100'],
            'select' => [Rule::in(array_keys($filter->options))],
        };
    }
}
