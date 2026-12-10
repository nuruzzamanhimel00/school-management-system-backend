<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\Student;
use Illuminate\Http\Request;

/**
 * Base for the student panel: every endpoint works on the signed-in student's own data only.
 */
abstract class StudentPanelController extends Controller
{
    protected function student(Request $request): Student
    {
        return $request->user()->student
            ?? throw new DomainException(__('messages.student_profile_missing'), 'student_profile_missing', 403);
    }
}
