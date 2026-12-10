<?php

namespace App\Services\Academic;

use App\Models\SchoolClass;
use App\Models\Section;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class SectionService extends CatalogService
{
    /** @var list<string> */
    protected array $searchable = ['name'];

    /** @var list<string> */
    protected array $sortable = ['id', 'name'];

    protected string $defaultSort = 'name';

    /** @var array<string, string> */
    protected array $filterable = ['school_class_id' => 'school_class_id', 'shift_id' => 'shift_id', 'is_active' => 'is_active'];

    /** @var list<string> */
    protected array $with = ['schoolClass', 'shift', 'classroom'];

    /** @var list<string> */
    protected array $withCount = [];

    protected function model(): string
    {
        return Section::class;
    }

    protected function noun(): string
    {
        return 'section';
    }

    protected function query(): Builder
    {
        return parent::query()->orderBy(SchoolClass::query()->select('sort_order')->whereColumn('school_classes.id', 'sections.school_class_id'));
    }

    protected function usage(Model $model): array
    {
        return $this->usedBy($model, [
            'online_exam_sections' => ['section_id', 'online exams'],
            'live_classes' => ['section_id', 'live classes'],
            'exam_results' => ['section_id', 'results'],
            'lesson_sections' => ['section_id', 'lessons'],
            'homeworks' => ['section_id', 'homework'],
            'class_teacher_assignments' => ['section_id', 'class teachers'],
            'teacher_subject_assignments' => ['section_id', 'teacher assignments'],
            'class_routines' => ['section_id', 'routines'],
        ]);
    }

    protected function optionLabel(Model $model): array
    {
        assert($model instanceof Section);
        $label = $model->schoolClass->name.' – '.$model->name.($model->shift ? ' ('.$model->shift->name.')' : '');
        $labelBn = ($model->schoolClass->name_bn ?? $model->schoolClass->name).' – '.$model->name.($model->shift ? ' ('.($model->shift->name_bn ?? $model->shift->name).')' : '');

        return ['label' => $label, 'label_bn' => $labelBn];
    }
}
