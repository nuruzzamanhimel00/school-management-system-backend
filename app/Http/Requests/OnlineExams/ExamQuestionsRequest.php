<?php

namespace App\Http\Requests\OnlineExams;

use Illuminate\Foundation\Http\FormRequest;

class ExamQuestionsRequest extends FormRequest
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
            'questions' => ['present', 'array', 'max:200'],
            'questions.*.question_id' => ['required', 'integer', 'distinct'],
            'questions.*.marks' => ['nullable', 'numeric', 'min:0.25', 'max:1000'],
        ];
    }
}
