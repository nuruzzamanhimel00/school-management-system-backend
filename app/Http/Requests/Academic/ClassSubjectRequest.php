<?php

namespace App\Http\Requests\Academic;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ClassSubjectRequest extends CatalogRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'school_class_id' => ['required', 'integer', Rule::exists('school_classes', 'id')],
            'subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')],
            'academic_group_id' => ['nullable', 'integer', Rule::exists('academic_groups', 'id')],
            'is_optional' => ['sometimes', 'boolean'],
            'full_marks' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'pass_marks' => ['nullable', 'numeric', 'min:0', 'max:1000', 'lte:full_marks'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * The group must be offered by the class, and (class, subject, group) must be unique — a NULL group
     * is not caught by the database unique index, so it is checked here.
     *
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $classId = $this->input('school_class_id');
            $groupId = $this->input('academic_group_id');

            if ($groupId !== null && ! DB::table('class_groups')->where('school_class_id', $classId)->where('academic_group_id', $groupId)->exists()) {
                $validator->errors()->add('academic_group_id', __('messages.group_not_offered'));

                return;
            }

            $duplicate = DB::table('class_subjects')
                ->where('school_class_id', $classId)
                ->where('subject_id', $this->input('subject_id'))
                ->where('academic_group_id', $groupId)
                ->when($this->routeId(), fn ($query, int $id) => $query->where('id', '!=', $id))
                ->exists();

            if ($duplicate) {
                $validator->errors()->add('subject_id', __('validation.unique', ['attribute' => 'subject']));
            }
        }];
    }
}
