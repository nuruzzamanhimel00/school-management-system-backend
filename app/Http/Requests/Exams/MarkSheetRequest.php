<?php

namespace App\Http\Requests\Exams;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Names one paper of one section — the grid query and the verify / approve / reopen actions.
 */
class MarkSheetRequest extends FormRequest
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
            'exam_subject_id' => ['required', 'integer'],
            'section_id' => ['required', 'integer'],
        ];
    }
}
