<?php

namespace App\Http\Controllers\Api\V1\Admin\OnlineExams;

use App\Http\Controllers\Api\V1\OnlineExams\Concerns\ManagesOnlineExams;
use App\Http\Controllers\Controller;
use App\Models\Teacher;
use Illuminate\Http\Request;

class OnlineExamController extends Controller
{
    use ManagesOnlineExams;

    protected function actingTeacher(Request $request): ?Teacher
    {
        return null;
    }
}
