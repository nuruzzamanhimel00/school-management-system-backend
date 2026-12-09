<?php

namespace App\Services\Academic;

use App\Models\Holiday;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class HolidayService extends CatalogService
{
    /** @var list<string> */
    protected array $searchable = ['title', 'title_bn'];

    /** @var list<string> */
    protected array $sortable = ['id', 'title', 'start_date', 'end_date'];

    protected string $defaultSort = '-start_date';

    /** @var array<string, string> */
    protected array $filterable = ['type' => 'type', 'academic_session_id' => 'academic_session_id'];

    /** @var list<string> */
    protected array $with = [];

    /** @var list<string> */
    protected array $withCount = [];

    protected function model(): string
    {
        return Holiday::class;
    }

    protected function noun(): string
    {
        return 'holiday';
    }

    protected function applyExtraFilters(Builder $query, array $filters): void
    {
        if (! empty($filters['from'])) {
            $query->whereDate('end_date', '>=', $filters['from']);
        }

        if (! empty($filters['to'])) {
            $query->whereDate('start_date', '<=', $filters['to']);
        }
    }

    protected function optionLabel(Model $model): array
    {
        return ['label' => (string) $model->getAttribute('title'), 'label_bn' => $model->getAttribute('title_bn')];
    }
}
