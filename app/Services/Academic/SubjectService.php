<?php

namespace App\Services\Academic;

use App\Models\Subject;
use Illuminate\Database\Eloquent\Model;

class SubjectService extends CatalogService
{
    /** @var list<string> */
    protected array $searchable = ['name', 'name_bn', 'code'];

    /** @var list<string> */
    protected array $sortable = ['id', 'name', 'code', 'type'];

    protected string $defaultSort = 'name';

    /** @var array<string, string> */
    protected array $filterable = ['type' => 'type', 'is_active' => 'is_active'];

    /** @var list<string> */
    protected array $with = [];

    /** @var list<string> */
    protected array $withCount = [];

    protected function model(): string
    {
        return Subject::class;
    }

    protected function noun(): string
    {
        return 'subject';
    }

    protected function usage(Model $model): array
    {
        return $this->usedBy($model, [
            'online_exams' => ['subject_id', 'online exams'],
            'questions' => ['subject_id', 'questions'],
            'live_classes' => ['subject_id', 'live classes'],
            'exam_subjects' => ['subject_id', 'exams'],
            'exam_result_subjects' => ['subject_id', 'results'],
            'chapters' => ['subject_id', 'chapters'],
            'lessons' => ['subject_id', 'lessons'],
            'homeworks' => ['subject_id', 'homework'],
            'class_subjects' => ['subject_id', 'class subjects'],
            'teacher_subject_assignments' => ['subject_id', 'teacher assignments'],
            'class_routines' => ['subject_id', 'routines'],
            'syllabi' => ['subject_id', 'syllabi'],
        ]);
    }
}
