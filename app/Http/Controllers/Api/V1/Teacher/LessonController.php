<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Http\Controllers\Api\V1\Learning\Concerns\ManagesLessons;
use App\Models\Teacher;
use Illuminate\Http\Request;

class LessonController extends TeacherPanelController
{
    use ManagesLessons;

    protected function actingTeacher(Request $request): ?Teacher
    {
        return $this->teacher($request);
    }
}
