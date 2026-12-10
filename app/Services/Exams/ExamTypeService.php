<?php

namespace App\Services\Exams;

use App\Models\ExamType;
use App\Services\Academic\CatalogService;
use Illuminate\Database\Eloquent\Model;

/**
 * The exam types list (Class Test, Half Yearly, …).
 */
class ExamTypeService extends CatalogService
{
    /** @var list<string> */
    protected array $searchable = ['name', 'name_bn', 'code'];

    /** @var list<string> */
    protected array $sortable = ['id', 'name', 'code', 'sort_order'];

    protected string $defaultSort = 'sort_order';

    /** @var array<string, string> */
    protected array $filterable = ['is_active' => 'is_active'];

    protected function model(): string
    {
        return ExamType::class;
    }

    protected function module(): string
    {
        return 'exams';
    }

    protected function noun(): string
    {
        return 'exam type';
    }

    protected function usage(Model $model): array
    {
        return $this->usedBy($model, ['exams' => ['exam_type_id', __('exams.usage_exams')]]);
    }
}
