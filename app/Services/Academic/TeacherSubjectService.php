<?php

namespace App\Services\Academic;

use App\Models\TeacherSubjectAssignment;
use Illuminate\Database\Eloquent\Model;

class TeacherSubjectService extends CatalogService
{
    /** @var list<string> */
    protected array $searchable = [];

    /** @var list<string> */
    protected array $sortable = ['id', 'created_at'];

    protected string $defaultSort = 'id';

    /** @var array<string, string> */
    protected array $filterable = [
        'academic_session_id' => 'academic_session_id',
        'section_id' => 'section_id',
        'teacher_id' => 'teacher_id',
        'subject_id' => 'subject_id',
    ];

    /** @var list<string> */
    protected array $with = ['session', 'section.schoolClass', 'section.shift', 'subject', 'teacher.user'];

    protected function model(): string
    {
        return TeacherSubjectAssignment::class;
    }

    protected function noun(): string
    {
        return 'teacher subject assignment';
    }

    protected function usage(Model $model): array
    {
        return [];
    }
}
