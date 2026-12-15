<x-mail::message :school="$school" :eyebrow="__('mail.eyebrows.account_created')" tone="brand">
# {{ __('mail.greeting', ['name' => $name]) }}

{{ __('mail.account_created.intro', ['role' => $role, 'school' => $school]) }}

<x-mail::panel>
{{ __('mail.account_created.login', ['email' => $email]) }}
</x-mail::panel>

<x-mail::button :url="$setPasswordUrl">
{{ __('mail.account_created.action') }}
</x-mail::button>

{{ __('mail.account_created.expires', ['count' => $minutes]) }}

<div class="signoff">
{{ __('mail.regards') }}<br>
<strong>{{ $school }}</strong>
</div>

<x-slot:subcopy>
{{ __('mail.account_created.outro') }}
</x-slot:subcopy>
</x-mail::message>
