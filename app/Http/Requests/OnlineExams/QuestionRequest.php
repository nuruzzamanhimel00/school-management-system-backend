<?php

namespace App\Http\Requests\OnlineExams;

use App\Enums\QuestionDifficulty;
use App\Enums\QuestionType;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class QuestionRequest extends FormRequest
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
        $mcq = $this->input('type') === QuestionType::Mcq->value;

        return [
            'question_category_id' => ['nullable', 'integer', Rule::exists('question_categories', 'id')],
            'school_class_id' => ['required', 'integer', Rule::exists('school_classes', 'id')],
            'subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')],
            'type' => ['required', Rule::enum(QuestionType::class)],
            'body' => ['required', 'string', 'max:5000'],
            'marks' => ['required', 'numeric', 'min:0.25', 'max:1000'],
            'difficulty' => ['required', Rule::enum(QuestionDifficulty::class)],
            'explanation' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['nullable', 'boolean'],
            'options' => $mcq ? ['required', 'array', 'min:2', 'max:6'] : ['exclude'],
            'options.*.text' => $mcq ? ['required', 'string', 'max:1000'] : ['exclude'],
            'options.*.is_correct' => $mcq ? ['required', 'boolean'] : ['exclude'],
        ];
    }

    /**
     * @return list<callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $options = $this->input('options');

            if ($this->input('type') !== QuestionType::Mcq->value || ! is_array($options)) {
                return;
            }

            $correct = array_filter($options, fn (mixed $o): bool => is_array($o) && filter_var($o['is_correct'] ?? false, FILTER_VALIDATE_BOOLEAN));

            if (count($correct) !== 1) {
                $validator->errors()->add('options', __('online_exams.one_correct_option'));
            }
        }];
    }
}
