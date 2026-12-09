<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $teacher_id
 * @property string $degree
 * @property string $institution
 * @property string|null $board_or_university
 * @property int|null $passing_year
 * @property string|null $result
 */
#[Fillable(['teacher_id', 'degree', 'institution', 'board_or_university', 'passing_year', 'result'])]
class TeacherQualification extends Model {}
