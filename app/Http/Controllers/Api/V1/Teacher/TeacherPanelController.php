<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\Teacher;
use Illuminate\Http\Request;

/**
 * Base for the teacher panel: every endpoint works on the signed-in teacher's own data only.
 */
abstract class TeacherPanelController extends Controller
{
    protected function teacher(Request $request): Teacher
    {
        $teacher = $request->user()?->teacher;

        if ($teacher === null) {
            throw new DomainException(__('messages.teacher_profile_missing'), 'teacher_profile_missing', 403);
        }

        return $teacher->loadMissing('user');
    }
}
