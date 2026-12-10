<?php

namespace App\Http\Requests\Engagement;

use App\Enums\LeaveStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviewStudentLeaveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in([LeaveStatus::Approved->value, LeaveStatus::Rejected->value])],
            'review_note' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function decision(): LeaveStatus
    {
        return LeaveStatus::from($this->string('status')->toString());
    }
}
