<?php

namespace App\Services\Reports;

use App\Models\AcademicSession;
use App\Models\Exam;
use App\Models\SchoolClass;
use App\Models\Section;

/**
 * The choices of the report filters, labelled in the current language.
 */
class FilterOptions
{
    /** @var array<string, list<array{value: int|string, label: string, class_id?: int}>> */
    private array $cache = [];

    /**
     * A filter as the catalogue describes it.
     *
     * @return array<string, mixed>
     */
    public function describe(ReportDefinition $definition, ReportFilter $filter): array
    {
        $data = [
            'name' => $filter->name,
            'label' => $this->label($filter),
            'type' => $filter->type,
            'required' => $filter->required,
        ];

        $options = $this->options($definition, $filter);

        return $options === null ? $data : $data + ['options' => $options];
    }

    /**
     * What was chosen, for the heading of a report.
     *
     * @param  array<string, mixed>  $values
     * @return list<array{label: string, value: string}>
     */
    public function chosen(ReportDefinition $definition, array $values): array
    {
        $chosen = [];

        foreach ($definition->filters as $filter) {
            if (! isset($values[$filter->name])) {
                continue;
            }

            $value = (string) $values[$filter->name];

            foreach ($this->options($definition, $filter) ?? [] as $option) {
                if ((string) $option['value'] === $value) {
                    $value = $option['label'];
                    break;
                }
            }

            $chosen[] = ['label' => $this->label($filter), 'value' => $value];
        }

        return $chosen;
    }

    private function label(ReportFilter $filter): string
    {
        return __('reports.filters.'.$filter->name);
    }

    /**
     * @return list<array{value: int|string, label: string, class_id?: int}>|null
     */
    private function options(ReportDefinition $definition, ReportFilter $filter): ?array
    {
        return match ($filter->type) {
            'session' => $this->cache['session'] ??= array_values(AcademicSession::query()->orderByDesc('start_date')->get()
                ->map(fn (AcademicSession $s): array => ['value' => $s->id, 'label' => $s->name])->all()),
            'class' => $this->cache['class'] ??= array_values(SchoolClass::query()->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn (SchoolClass $c): array => ['value' => $c->id, 'label' => $this->localized($c->name, $c->name_bn)])->all()),
            'section' => $this->sections($definition->filter('school_class_id') === null),
            'exam' => $this->cache['exam'] ??= array_values(Exam::query()->with('academicSession')->latest('start_date')->latest('id')->get()
                ->map(fn (Exam $e): array => ['value' => $e->id, 'label' => $this->localized($e->name, $e->name_bn).' ('.$e->academicSession->name.')'])->all()),
            'select' => array_map(
                fn (string $value, string $key): array => ['value' => $value, 'label' => __($key)],
                array_keys($filter->options),
                array_values($filter->options),
            ),
            default => null,
        };
    }

    /**
     * Section names repeat between classes, so the class is part of the label when the report has no class filter.
     *
     * @return list<array{value: int, label: string, class_id: int}>
     */
    private function sections(bool $withClass): array
    {
        return array_values(Section::query()->with('schoolClass')->get()
            ->sortBy(fn (Section $s): array => [$s->schoolClass->sort_order, $s->name])
            ->map(fn (Section $s): array => [
                'value' => $s->id,
                'label' => $withClass ? $this->localized($s->schoolClass->name, $s->schoolClass->name_bn).' – '.$s->name : $s->name,
                'class_id' => $s->school_class_id,
            ])->all());
    }

    private function localized(string $name, ?string $nameBn): string
    {
        return app()->getLocale() === 'bn' && $nameBn !== null && $nameBn !== '' ? $nameBn : $name;
    }
}
