<?php

namespace App\Services\Academic;

use App\Models\Shift;
use App\Support\TimeValue;
use Illuminate\Database\Eloquent\Model;

class ShiftService extends CatalogService
{
    /** @var list<string> */
    protected array $searchable = ['name', 'name_bn'];

    /** @var list<string> */
    protected array $sortable = ['id', 'name', 'start_time'];

    protected string $defaultSort = 'start_time';

    /** @var array<string, string> */
    protected array $filterable = ['is_active' => 'is_active'];

    /** @var list<string> */
    protected array $with = [];

    /** @var list<string> */
    protected array $withCount = ['periods', 'sections'];

    protected function model(): string
    {
        return Shift::class;
    }

    protected function noun(): string
    {
        return 'shift';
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
        return $this->usedBy($model, ['periods' => ['shift_id', 'periods'], 'sections' => ['shift_id', 'sections']]);
    }
}
