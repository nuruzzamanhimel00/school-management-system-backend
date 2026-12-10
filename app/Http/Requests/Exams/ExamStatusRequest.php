<?php

namespace App\Http\Requests\Exams;

use App\Enums\ExamStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExamStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Publishing happens through result publication only.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in([ExamStatus::Draft->value, ExamStatus::Scheduled->value])],
        ];
    }
}
