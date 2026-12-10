<?php

namespace App\Http\Requests\Settings;

use App\Support\SettingsRepository;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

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

    /**
     * The stored SMTP password must not follow the settings to another server.
     *
     * @return list<Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->route('group') !== 'mail' || $this->filled('password') || ! $this->filled('host')) {
                return;
            }

            $settings = app(SettingsRepository::class);

            if ($settings->group('mail')['password_set'] && $this->input('host') !== $settings->get('mail', 'host')) {
                $validator->errors()->add('password', __('messages.mail_password_again'));
            }
        }];
    }
}
