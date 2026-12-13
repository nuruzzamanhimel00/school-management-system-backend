<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The picture is sent as `file`; the route's {asset} (logo or favicon) decides what it may be.
 */
class InstitutionBrandingRequest extends FormRequest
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
        // No SVG: an uploaded vector file can carry scripts.
        $rule = $this->route('asset') === 'favicon'
            ? ['required', 'file', 'mimes:png,ico,jpg,jpeg,webp', 'max:512']
            : ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'];

        return ['file' => $rule];
    }
}
