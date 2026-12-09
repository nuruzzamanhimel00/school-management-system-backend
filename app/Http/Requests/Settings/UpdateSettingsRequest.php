<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Rules come from config/settings.php for the group in the URL.
 */
class UpdateSettingsRequest extends FormRequest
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
        $group = (string) $this->route('group');

        abort_unless(array_key_exists($group, config('settings')), 404);

        $rules = [];

        foreach (config("settings.$group") as $key => $schema) {
            $rules[$key] = ['sometimes', ...$schema['rules']];
        }

        return $rules;
    }
}
