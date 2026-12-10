<?php

namespace App\Services\Academic;

use App\Models\AcademicGroup;
use Illuminate\Database\Eloquent\Model;

class AcademicGroupService extends CatalogService
{
    /** @var list<string> */
    protected array $searchable = ['name', 'name_bn'];

    /** @var list<string> */
    protected array $sortable = ['id', 'name'];

    protected string $defaultSort = 'name';

    /** @var array<string, string> */
    protected array $filterable = ['is_active' => 'is_active'];

    /** @var list<string> */
    protected array $with = [];

    /** @var list<string> */
    protected array $withCount = [];

    protected function model(): string
    {
        return AcademicGroup::class;
    }

    protected function noun(): string
    {
        return 'group';
    }

    protected function usage(Model $model): array
    {
        return $this->usedBy($model, ['class_groups' => ['academic_group_id', 'classes'], 'class_subjects' => ['academic_group_id', 'class subjects'], 'fee_structures' => ['academic_group_id', 'fee structures']]);
    }
}
