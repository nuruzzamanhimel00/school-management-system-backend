<?php

namespace App\Services\Academic;

use App\Models\Department;
use Illuminate\Database\Eloquent\Model;

class DepartmentService extends CatalogService
{
    /** @var list<string> */
    protected array $searchable = ['name', 'name_bn', 'code'];

    /** @var list<string> */
    protected array $sortable = ['id', 'name', 'code'];

    protected string $defaultSort = 'name';

    /** @var array<string, string> */
    protected array $filterable = ['is_active' => 'is_active'];

    /** @var list<string> */
    protected array $with = [];

    /** @var list<string> */
    protected array $withCount = ['teachers'];

    protected function model(): string
    {
        return Department::class;
    }

    protected function noun(): string
    {
        return 'department';
    }

    protected function usage(Model $model): array
    {
        return $this->usedBy($model, ['teachers' => ['department_id', 'teachers']]);
    }
}
