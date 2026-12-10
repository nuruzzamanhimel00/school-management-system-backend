<?php

namespace App\Http\Requests\Learning;

use App\Models\Chapter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChapterRequest extends FormRequest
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
        $creating = $this->isMethod('post');
        $current = $creating ? null : Chapter::query()->find((int) $this->route('id'));

        $unique = Rule::unique('chapters', 'title')
            ->where('school_class_id', $current->school_class_id ?? $this->integer('school_class_id'))
            ->where('subject_id', $current->subject_id ?? $this->integer('subject_id'))
            ->ignore($current?->id);

        return [
            'school_class_id' => $creating ? ['required', 'integer', Rule::exists('school_classes', 'id')] : ['prohibited'],
            'subject_id' => $creating ? ['required', 'integer', Rule::exists('subjects', 'id')] : ['prohibited'],
            'title' => ['required', 'string', 'max:150', $unique],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ];
    }
}
