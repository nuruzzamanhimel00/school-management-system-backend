<?php

namespace App\Http\Resources\Fees;

use App\Models\AcademicGroup;
use App\Models\Discount;
use App\Models\FeeType;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;

/**
 * The short reference, student and user shapes used across the fee responses.
 */
class FeeBrief
{
    /**
     * The `{id, name, name_bn}` shape.
     *
     * @return array{id: int, name: string, name_bn: string|null}
     */
    public static function ref(SchoolClass|AcademicGroup|FeeType|Discount $model): array
    {
        return ['id' => $model->id, 'name' => $model->name, 'name_bn' => $model->name_bn];
    }

    /**
     * @return array{id: int, name: string, name_bn: string|null, student_uid: string}
     */
    public static function student(Student $student): array
    {
        return ['id' => $student->id, 'name' => $student->name, 'name_bn' => $student->name_bn, 'student_uid' => $student->student_uid];
    }

    /**
     * @return array{id: int, name: string}|null
     */
    public static function user(?User $user): ?array
    {
        return $user === null ? null : ['id' => $user->id, 'name' => $user->name];
    }
}
