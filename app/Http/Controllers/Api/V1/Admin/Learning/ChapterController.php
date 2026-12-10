<?php

namespace App\Http\Controllers\Api\V1\Admin\Learning;

use App\Http\Controllers\Api\V1\Learning\Concerns\ManagesChapters;
use App\Http\Controllers\Controller;
use App\Models\Teacher;
use Illuminate\Http\Request;

class ChapterController extends Controller
{
    use ManagesChapters;

    protected function actingTeacher(Request $request): ?Teacher
    {
        return null;
    }
}
