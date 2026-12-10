<?php

namespace App\Http\Controllers\Api\V1\Admin\Learning;

use App\Http\Controllers\Api\V1\Learning\Concerns\ManagesLessons;
use App\Http\Controllers\Controller;
use App\Models\Teacher;
use Illuminate\Http\Request;

class LessonController extends Controller
{
    use ManagesLessons;

    protected function actingTeacher(Request $request): ?Teacher
    {
        return null;
    }
}
