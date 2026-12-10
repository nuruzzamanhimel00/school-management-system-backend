<?php

namespace App\Http\Requests\Settings;

use App\Support\SchoolPreferences;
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
     * @return list<Closure>
     */
    public function after(): array
    {
        return [$this->mailPasswordFollowsHost(...), $this->daysDoNotOverlap(...)];
    }

    /**
     * A day cannot be both a working day and a weekend day. The list not sent is taken from the settings.
     */
    private function daysDoNotOverlap(Validator $validator): void
    {
        $sent = array_values(array_filter(['weekend_days', 'working_days'], fn (string $key): bool => $this->exists($key)));

        if ($this->route('group') !== 'academic' || $sent === [] || $validator->errors()->isNotEmpty()) {
            return;
        }

        $days = fn (string $key): array => SchoolPreferences::parseDays((string) ($this->exists($key)
            ? $this->input($key)
            : app(SettingsRepository::class)->get('academic', $key)));

        if (array_intersect($days('working_days'), $days('weekend_days')) !== []) {
            $validator->errors()->add($sent[0], __('messages.days_overlap'));
        }
    }

    /**
     * The stored SMTP password must not follow the settings to another server.
     */
    private function mailPasswordFollowsHost(Validator $validator): void
    {
        if ($this->route('group') !== 'mail' || $this->filled('password') || ! $this->filled('host')) {
            return;
        }

        $settings = app(SettingsRepository::class);

        if ($settings->group('mail')['password_set'] && $this->input('host') !== $settings->get('mail', 'host')) {
            $validator->errors()->add('password', __('messages.mail_password_again'));
        }
    }
}
