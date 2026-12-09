<?php

namespace App\Services\Academic;

use App\Models\Period;
use App\Support\TimeValue;
use Illuminate\Database\Eloquent\Model;

class PeriodService extends CatalogService
{
    /** @var list<string> */
    protected array $searchable = ['name'];

    /** @var list<string> */
    protected array $sortable = ['id', 'sort_order', 'start_time', 'name'];

    protected string $defaultSort = 'sort_order';

    /** @var array<string, string> */
    protected array $filterable = ['shift_id' => 'shift_id', 'is_break' => 'is_break'];

    /** @var list<string> */
    protected array $with = ['shift'];

    /** @var list<string> */
    protected array $withCount = [];

    protected function model(): string
    {
        return Period::class;
    }

    protected function noun(): string
    {
        return 'period';
    }

    protected function prepare(array $data): array
    {
        foreach (['start_time', 'end_time'] as $field) {
            if (isset($data[$field])) {
                $data[$field] = TimeValue::normalize((string) $data[$field]);
            }
        }

        return $data;
    }

    protected function usage(Model $model): array
    {
        return $this->usedBy($model, ['class_routines' => ['period_id', 'routines']]);
    }

    protected function optionLabel(Model $model): array
    {
        assert($model instanceof Period);
        $time = TimeValue::short($model->start_time).'–'.TimeValue::short($model->end_time);

        return ['label' => "{$model->name} ($time)", 'label_bn' => null];
    }
}
