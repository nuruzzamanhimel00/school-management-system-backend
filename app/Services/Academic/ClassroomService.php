<?php

namespace App\Services\Academic;

use App\Models\Classroom;
use Illuminate\Database\Eloquent\Model;

class ClassroomService extends CatalogService
{
    /** @var list<string> */
    protected array $searchable = ['name', 'room_no', 'building'];

    /** @var list<string> */
    protected array $sortable = ['id', 'name', 'capacity'];

    protected string $defaultSort = 'name';

    /** @var array<string, string> */
    protected array $filterable = ['is_active' => 'is_active'];

    /** @var list<string> */
    protected array $with = [];

    /** @var list<string> */
    protected array $withCount = [];

    protected function model(): string
    {
        return Classroom::class;
    }

    protected function noun(): string
    {
        return 'classroom';
    }

    protected function usage(Model $model): array
    {
        return $this->usedBy($model, ['sections' => ['classroom_id', 'sections'], 'class_routines' => ['classroom_id', 'routines'], 'exam_subjects' => ['classroom_id', 'exams'], 'exam_seat_plans' => ['classroom_id', 'seat plans'], 'exam_invigilators' => ['classroom_id', 'invigilation']]);
    }

    protected function optionLabel(Model $model): array
    {
        return ['label' => (string) $model->getAttribute('name'), 'label_bn' => null];
    }
}
