<?php

namespace App\Services\Reports;

/**
 * One input of a report. `session`, `class`, `section` and `exam` are record ids; `select` has fixed values.
 */
final readonly class ReportFilter
{
    /**
     * @param  'session'|'class'|'section'|'exam'|'date'|'month'|'year'|'select'  $type
     * @param  array<string, string>  $options  value => translation key, for `select` filters
     */
    public function __construct(
        public string $name,
        public string $type,
        public bool $required = false,
        public array $options = [],
    ) {}
}
