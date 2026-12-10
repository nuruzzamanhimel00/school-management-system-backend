<?php

namespace App\Http\Controllers\Api\V1\Admin\OnlineExams;

use App\Http\Controllers\Api\V1\OnlineExams\Concerns\ManagesLiveClasses;
use App\Http\Controllers\Controller;
use App\Models\Teacher;
use Illuminate\Http\Request;

class LiveClassController extends Controller
{
    use ManagesLiveClasses;

    protected function actingTeacher(Request $request): ?Teacher
    {
        return null;
    }
}
