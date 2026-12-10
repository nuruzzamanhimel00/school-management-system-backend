<?php

namespace App\Http\Requests\Website;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class NewsRequest extends FormRequest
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
            'title' => ['required', 'string', 'max:200'],
            'title_bn' => ['nullable', 'string', 'max:200'],
            // Left empty, the slug comes from the title on create and stays as it is on update.
            'slug' => ['nullable', 'string', 'max:200', 'alpha_dash:ascii', Rule::unique('news_posts', 'slug')->ignore($this->route('id'))],
            'body' => ['required', 'string', 'max:50000'],
            'body_bn' => ['nullable', 'string', 'max:50000'],
            'meta_title' => ['nullable', 'string', 'max:160'],
            'meta_description' => ['nullable', 'string', 'max:300'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'remove_image' => ['sometimes', 'boolean'],
        ];
    }
}
