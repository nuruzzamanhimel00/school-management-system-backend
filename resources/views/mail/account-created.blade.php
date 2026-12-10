<x-mail::message>
# {{ __('mail.greeting', ['name' => $name]) }}

{{ __('mail.account_created.intro', ['role' => $role, 'school' => $school]) }}

{{ __('mail.account_created.login', ['email' => $email]) }}

<x-mail::button :url="$setPasswordUrl">
{{ __('mail.account_created.action') }}
</x-mail::button>

{{ __('mail.account_created.expires', ['count' => $minutes]) }}

{{ __('mail.account_created.outro') }}

{{ __('mail.regards') }}<br>
{{ $school }}
</x-mail::message>
