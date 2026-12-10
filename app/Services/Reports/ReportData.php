<?php

namespace App\Services\Reports;

/**
 * A built report, the same table whether it goes out as JSON, PDF or Excel. Column types are
 * `text`, `int`, `decimal`, `money` (decimal strings) and `percent`.
 */
final readonly class ReportData
{
    /**
     * @param  list<array{label: string, value: string}>  $filters
     * @param  list<array{key: string, label: string, type: string}>  $columns
     * @param  list<array<string, string|int|float|null>>  $rows
     * @param  list<array{label: string, value: string|int|float, type: string}>  $summary
     */
    public function __construct(
        public string $title,
        public array $filters,
        public array $columns,
        public array $rows,
        public array $summary,
    ) {}

    /**
     * The JSON shape of docs/api-spec.md §3F.6.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'filters' => $this->filters,
            'columns' => array_map(fn (array $column): array => [
                'key' => $column['key'],
                'label' => $column['label'],
                'align' => $column['type'] === 'text' ? 'left' : 'right',
            ], $this->columns),
            'rows' => $this->rows,
            'summary' => array_map(fn (array $item): array => ['label' => $item['label'], 'value' => $item['value']], $this->summary),
        ];
    }
}
