<?php

namespace App\Http\Controllers\Api\V1\Admin\Learning;

use App\Http\Controllers\Api\V1\Learning\Concerns\ManagesHomework;
use App\Http\Controllers\Controller;
use App\Models\Teacher;
use Illuminate\Http\Request;

class HomeworkController extends Controller
{
    use ManagesHomework;

    protected function actingTeacher(Request $request): ?Teacher
    {
        return null;
    }
}
