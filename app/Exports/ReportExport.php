<?php

namespace App\Exports;

use App\Services\Reports\ReportData;
use App\Support\Money;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * A report as a worksheet. Money, marks and counts are real numbers. Every string is written as a text
 * cell, so that user-entered text such as "=HYPERLINK(...)" can never run as a formula.
 */
class ReportExport extends DefaultValueBinder implements FromArray, ShouldAutoSize, WithCustomValueBinder, WithStrictNullComparison, WithStyles, WithTitle
{
    private const FORMATS = ['money' => '#,##0.00', 'decimal' => '0.00', 'percent' => '0.00', 'int' => '0'];

    /** @var list<list<string|int|float|null>> a blank line holds one empty string, or the writer would drop it */
    private array $lines = [];

    private int $headingRow = 0;

    private int $summaryRow = 0;

    public function __construct(private readonly ReportData $report)
    {
        $this->lines[] = [$report->title];

        foreach ($report->filters as $filter) {
            $this->lines[] = [$filter['label'], $filter['value']];
        }

        $this->lines[] = [''];
        $this->lines[] = array_column($report->columns, 'label');
        $this->headingRow = count($this->lines);

        foreach ($report->rows as $row) {
            $this->lines[] = array_map(fn (array $column): string|int|float|null => $this->value($row[$column['key']] ?? null, $column['type']), $report->columns);
        }

        $this->lines[] = [''];
        $this->summaryRow = count($this->lines) + 1;

        foreach ($report->summary as $item) {
            $this->lines[] = [$item['label'], $this->value($item['value'], $item['type'])];
        }
    }

    public function array(): array
    {
        return $this->lines;
    }

    public function title(): string
    {
        // Sheet names allow 31 characters and none of []:*?/\.
        return mb_substr((string) preg_replace('/[\[\]:*?\/\\\\]/u', ' ', $this->report->title), 0, 31);
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            if (preg_match('/^[=+\-@\t\r]/', $value) === 1) {
                // Keeps the text literal even after it is edited in the spreadsheet.
                $cell->getStyle()->setQuotePrefix(true);
            }

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function styles(Worksheet $sheet): ?array
    {
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $last = Coordinate::stringFromColumnIndex(max(1, count($this->report->columns)));
        $sheet->getStyle("A{$this->headingRow}:{$last}{$this->headingRow}")->getFont()->setBold(true);

        $firstRow = $this->headingRow + 1;
        $lastRow = $this->headingRow + count($this->report->rows);

        foreach ($this->report->columns as $index => $column) {
            if (isset(self::FORMATS[$column['type']]) && $lastRow >= $firstRow) {
                $letter = Coordinate::stringFromColumnIndex($index + 1);
                $sheet->getStyle("{$letter}{$firstRow}:{$letter}{$lastRow}")->getNumberFormat()->setFormatCode(self::FORMATS[$column['type']]);
            }
        }

        foreach ($this->report->summary as $offset => $item) {
            if (isset(self::FORMATS[$item['type']])) {
                $sheet->getStyle('B'.($this->summaryRow + $offset))->getNumberFormat()->setFormatCode(self::FORMATS[$item['type']]);
            }
        }

        return null;
    }

    private function value(string|int|float|null $value, string $type): string|int|float|null
    {
        if ($value === null) {
            return null;
        }

        return match ($type) {
            'money' => Money::toCents($value) / 100,
            'int' => (int) $value,
            'decimal', 'percent' => (float) $value,
            default => (string) $value,
        };
    }
}
