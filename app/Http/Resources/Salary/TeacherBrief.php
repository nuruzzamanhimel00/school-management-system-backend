<?php

namespace App\Http\Resources\Salary;

use App\Models\Teacher;

class TeacherBrief
{
    /**
     * @return array{id: int, name: string, name_bn: string|null, employee_id: string, designation: string}
     */
    public static function make(Teacher $teacher): array
    {
        return [
            'id' => $teacher->id,
            'name' => $teacher->user->name,
            'name_bn' => $teacher->name_bn,
            'employee_id' => $teacher->employee_id,
            'designation' => $teacher->designation,
        ];
    }
}
