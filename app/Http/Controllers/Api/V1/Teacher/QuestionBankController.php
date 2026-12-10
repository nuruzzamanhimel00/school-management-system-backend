<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Http\Controllers\Api\V1\OnlineExams\Concerns\ManagesQuestionBank;
use App\Models\Teacher;
use Illuminate\Http\Request;

class QuestionBankController extends TeacherPanelController
{
    use ManagesQuestionBank;

    protected function actingTeacher(Request $request): ?Teacher
    {
        return $this->teacher($request);
    }
}
