<?php

namespace App\Http\Controllers\Api\V1\Admin\OnlineExams;

use App\Http\Controllers\Api\V1\OnlineExams\Concerns\ManagesQuestionBank;
use App\Http\Controllers\Controller;
use App\Models\Teacher;
use Illuminate\Http\Request;

class QuestionBankController extends Controller
{
    use ManagesQuestionBank;

    protected function actingTeacher(Request $request): ?Teacher
    {
        return null;
    }
}
