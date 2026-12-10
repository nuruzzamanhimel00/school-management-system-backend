<?php

namespace App\Services\Academic;

use App\Models\SchoolClass;
use Illuminate\Database\Eloquent\Model;

class SchoolClassService extends CatalogService
{
    /** @var list<string> */
    protected array $searchable = ['name', 'name_bn'];

    /** @var list<string> */
    protected array $sortable = ['id', 'name', 'level', 'sort_order'];

    protected string $defaultSort = 'sort_order';

    /** @var array<string, string> */
    protected array $filterable = ['stage' => 'stage', 'is_active' => 'is_active'];

    /** @var list<string> */
    protected array $with = ['groups'];

    /** @var list<string> */
    protected array $withCount = ['sections'];

    protected function model(): string
    {
        return SchoolClass::class;
    }

    protected function noun(): string
    {
        return 'class';
    }

    protected function prepare(array $data): array
    {
        unset($data['group_ids']);

        if (empty($data['stage']) && isset($data['level'])) {
            $data['stage'] = (int) $data['level'] >= 11 ? 'college' : 'school';
        }

        return $data;
    }

    protected function afterSave(Model $model, array $data): void
    {
        if (array_key_exists('group_ids', $data)) {
            assert($model instanceof SchoolClass);
            $model->groups()->sync($data['group_ids'] ?? []);
        }
    }

    protected function usage(Model $model): array
    {
        return $this->usedBy($model, [
            'online_exams' => ['school_class_id', 'online exams'],
            'questions' => ['school_class_id', 'questions'],
            'live_classes' => ['school_class_id', 'live classes'],
            'admission_circular_classes' => ['school_class_id', 'admission circulars'],
            'exam_classes' => ['school_class_id', 'exams'],
            'fee_structures' => ['school_class_id', 'fee structures'],
            'chapters' => ['school_class_id', 'chapters'],
            'lessons' => ['school_class_id', 'lessons'],
            'homeworks' => ['school_class_id', 'homework'],
            'sections' => ['school_class_id', 'sections'],
            'class_subjects' => ['school_class_id', 'class subjects'],
            'syllabi' => ['school_class_id', 'syllabi'],
        ]);
    }
}
