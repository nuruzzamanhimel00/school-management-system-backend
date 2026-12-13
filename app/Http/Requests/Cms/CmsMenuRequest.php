<?php

namespace App\Http\Requests\Cms;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CmsMenuRequest extends FormRequest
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
            'items' => ['required', 'array', 'min:1'],
            // Only items of this menu: ids of the other location (or unknown ids) are rejected.
            'items.*.id' => ['required', 'integer', 'distinct', Rule::exists('cms_menu_items', 'id')->where('location', $this->route('location'))],
            'items.*.label' => ['required', 'string', 'max:150'],
            'items.*.label_bn' => ['nullable', 'string', 'max:150'],
            'items.*.is_active' => ['sometimes', 'boolean'],
            'items.*.sort_order' => ['sometimes', 'integer', 'between:0,65535'],
        ];
    }
}
