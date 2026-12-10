<?php

namespace App\Http\Requests\Engagement;

use App\Http\Requests\Teachers\LeaveApplicationRequest;

/**
 * Same rules as a teacher's application. A guardian also names the child.
 */
class StudentLeaveRequest extends LeaveApplicationRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $rules = parent::rules();

        if ($this->is('api/v1/parent/*')) {
            $rules['student_id'] = ['required', 'integer'];
        }

        return $rules;
    }
}
