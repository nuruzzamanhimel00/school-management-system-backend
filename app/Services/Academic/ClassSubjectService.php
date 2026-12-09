<?php

namespace App\Services\Academic;

use App\Models\ClassSubject;
use Illuminate\Database\Eloquent\Model;

class ClassSubjectService extends CatalogService
{
    /** @var list<string> */
    protected array $searchable = [];

    /** @var list<string> */
    protected array $sortable = ['id', 'sort_order'];

    protected string $defaultSort = 'sort_order';

    /** @var array<string, string> */
    protected array $filterable = ['school_class_id' => 'school_class_id', 'subject_id' => 'subject_id', 'academic_group_id' => 'academic_group_id', 'is_optional' => 'is_optional', 'is_active' => 'is_active'];

    /** @var list<string> */
    protected array $with = ['subject', 'group', 'schoolClass'];

    /** @var list<string> */
    protected array $withCount = [];

    protected function model(): string
    {
        return ClassSubject::class;
    }

    protected function noun(): string
    {
        return 'class subject';
    }

    protected function usage(Model $model): array
    {
        return [];
    }

    protected function optionLabel(Model $model): array
    {
        assert($model instanceof ClassSubject);

        return ['label' => $model->subject->name, 'label_bn' => $model->subject->name_bn];
    }
}
