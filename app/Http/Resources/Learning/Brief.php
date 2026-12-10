<?php

namespace App\Http\Resources\Learning;

use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Teacher;

/**
 * The `{id, name, name_bn}` shape used for classes, subjects and teachers.
 */
class Brief
{
    /**
     * @return array{id: int, name: string, name_bn: string|null}
     */
    public static function of(SchoolClass|Subject $model): array
    {
        return ['id' => $model->id, 'name' => $model->name, 'name_bn' => $model->name_bn];
    }

    /**
     * @return array{id: int, name: string, name_bn: string|null}
     */
    public static function teacher(Teacher $teacher): array
    {
        return ['id' => $teacher->id, 'name' => $teacher->user->name, 'name_bn' => $teacher->name_bn];
    }
}
