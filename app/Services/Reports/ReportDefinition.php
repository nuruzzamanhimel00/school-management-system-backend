<?php

namespace App\Services\Reports;

use Closure;

/**
 * A report of the catalogue: its filters and how to build its table from validated filter values.
 */
final readonly class ReportDefinition
{
    /**
     * @param  list<ReportFilter>  $filters
     * @param  Closure(array<string, mixed>): array{columns: list<array{key: string, label: string, type: string}>, rows: list<array<string, string|int|float|null>>, summary: list<array{label: string, value: string|int|float, type: string}>}  $build
     */
    public function __construct(
        public string $group,
        public string $report,
        public array $filters,
        public Closure $build,
    ) {}

    public function label(): string
    {
        return __("reports.titles.{$this->group}.{$this->report}");
    }

    public function filter(string $name): ?ReportFilter
    {
        foreach ($this->filters as $filter) {
            if ($filter->name === $name) {
                return $filter;
            }
        }

        return null;
    }
}
