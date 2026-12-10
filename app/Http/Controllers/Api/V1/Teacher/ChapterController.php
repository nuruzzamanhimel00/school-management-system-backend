<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Http\Controllers\Api\V1\Learning\Concerns\ManagesChapters;
use App\Models\Teacher;
use Illuminate\Http\Request;

class ChapterController extends TeacherPanelController
{
    use ManagesChapters;

    protected function actingTeacher(Request $request): ?Teacher
    {
        return $this->teacher($request);
    }
}
