<?php

namespace App\Services\Salary;

use App\Models\Teacher;
use Illuminate\Database\Eloquent\Builder;

/**
 * `?search=` of the salary lists: teacher name (either language) or employee ID.
 */
class TeacherSearch
{
    /**
     * @param  Builder<Teacher>  $query
     */
    public static function apply(Builder $query, string $term): void
    {
        $query->where(fn (Builder $q) => $q->where('employee_id', 'like', "%$term%")
            ->orWhere('name_bn', 'like', "%$term%")
            ->orWhereHas('user', fn (Builder $user) => $user->where('name', 'like', "%$term%")));
    }
}
