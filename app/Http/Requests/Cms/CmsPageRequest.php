<?php

namespace App\Http\Requests\Cms;

use App\Enums\CmsContentType;
use App\Models\CmsPage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CmsPageRequest extends FormRequest
{
    private ?CmsPage $page = null;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * The page named in the URL (404 for an unknown slug, before any validation message).
     */
    public function page(): CmsPage
    {
        return $this->page ??= CmsPage::query()->with('contents')->where('slug', $this->route('slug'))->firstOrFail();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $image = ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'];

        return [
            'title' => ['required', 'string', 'max:200'],
            'title_bn' => ['nullable', 'string', 'max:200'],
            'meta_title' => ['nullable', 'string', 'max:160'],
            'meta_title_bn' => ['nullable', 'string', 'max:160'],
            'meta_description' => ['nullable', 'string', 'max:300'],
            'meta_description_bn' => ['nullable', 'string', 'max:300'],
            'is_active' => ['sometimes', 'boolean'],
            'banner' => $image,
            'remove_banner' => ['sometimes', 'boolean'],
            'contents' => ['sometimes', 'array'],
            // A key that does not belong to this page is rejected, so the form cannot invent slots.
            'contents.*.key' => ['required', 'string', 'distinct', Rule::exists('cms_page_contents', 'key')->where('cms_page_id', $this->page()->id)],
            'contents.*.value' => ['nullable', 'string', 'max:20000'],
            'contents.*.value_bn' => ['nullable', 'string', 'max:20000'],
            'contents.*.image' => $image,
            'contents.*.remove_image' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['contents.*.key.exists' => __('cms.unknown_key')];
    }

    /**
     * @return list<\Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $page = $this->page();

            if ($page->is_locked && $this->has('is_active') && ! $this->boolean('is_active')) {
                $validator->errors()->add('is_active', __('cms.page_locked'));
            }

            $types = $page->contents->pluck('type', 'key');

            foreach ((array) $this->input('contents', []) as $index => $item) {
                $isPicture = $this->hasFile("contents.$index.image") || $this->boolean("contents.$index.remove_image");

                if ($isPicture && $types->get($item['key'] ?? '') !== CmsContentType::Image) {
                    $validator->errors()->add("contents.$index.image", __('cms.not_a_picture'));
                }
            }
        }];
    }
}
