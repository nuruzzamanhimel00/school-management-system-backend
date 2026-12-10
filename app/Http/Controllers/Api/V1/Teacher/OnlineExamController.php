<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Http\Controllers\Api\V1\OnlineExams\Concerns\ManagesOnlineExams;
use App\Models\Teacher;
use Illuminate\Http\Request;

class OnlineExamController extends TeacherPanelController
{
    use ManagesOnlineExams;

    protected function actingTeacher(Request $request): ?Teacher
    {
        return $this->teacher($request);
    }
}
