<?php

namespace App\Services\Reports;

use App\Models\AcademicSession;

/**
 * Helpers shared by the report groups.
 */
abstract class ReportGroup
{
    /**
     * @return list<ReportDefinition>
     */
    abstract public function definitions(): array;

    /**
     * @return array{key: string, label: string, type: string}
     */
    protected function column(string $key, string $type = 'text'): array
    {
        return ['key' => $key, 'label' => __('reports.columns.'.$key), 'type' => $type];
    }

    /**
     * @return array{label: string, value: string|int|float, type: string}
     */
    protected function total(string $key, string|int|float $value, string $type = 'int'): array
    {
        return ['label' => __('reports.summary.'.$key), 'value' => $value, 'type' => $type];
    }

    /**
     * A single translated line.
     */
    protected function text(string $key): string
    {
        $text = __($key);

        return is_string($text) ? $text : $key;
    }

    /**
     * The `name_bn` of a record in Bengali (when it has one), its `name` otherwise.
     */
    protected function localized(string $name, ?string $nameBn = null): string
    {
        return app()->getLocale() === 'bn' && $nameBn !== null && $nameBn !== '' ? $nameBn : $name;
    }

    /**
     * The chosen academic session, or the current one.
     *
     * @param  array<string, mixed>  $filters
     */
    protected function sessionId(array $filters): ?int
    {
        return isset($filters['academic_session_id']) ? (int) $filters['academic_session_id'] : AcademicSession::current()?->id;
    }
}
