<?php

namespace App\Http\Requests\OnlineExams;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A student's answers: required (may be empty) when autosaving, optional when submitting.
 */
class AnswersRequest extends FormRequest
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
            'answers' => [$this->isMethod('PUT') ? 'present' : 'nullable', 'array', 'max:200'],
            'answers.*.question_id' => ['required', 'integer', 'distinct'],
            'answers.*.question_option_id' => ['nullable', 'integer'],
            'answers.*.answer_text' => ['nullable', 'string', 'max:10000'],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function answers(): array
    {
        return array_values($this->validated('answers') ?? []);
    }
}
