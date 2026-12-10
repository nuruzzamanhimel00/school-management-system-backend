<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Http\Controllers\Api\V1\OnlineExams\Concerns\ManagesLiveClasses;
use App\Models\Teacher;
use Illuminate\Http\Request;

class LiveClassController extends TeacherPanelController
{
    use ManagesLiveClasses;

    protected function actingTeacher(Request $request): ?Teacher
    {
        return $this->teacher($request);
    }
}
