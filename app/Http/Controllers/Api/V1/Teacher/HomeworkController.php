<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Http\Controllers\Api\V1\Learning\Concerns\ManagesHomework;
use App\Models\Teacher;
use Illuminate\Http\Request;

class HomeworkController extends TeacherPanelController
{
    use ManagesHomework;

    protected function actingTeacher(Request $request): ?Teacher
    {
        return $this->teacher($request);
    }
}
