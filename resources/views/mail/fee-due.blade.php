<x-mail::message>
# {{ __('fees.mail.due.title') }}

{{ __('fees.mail.due.intro', ['name' => $studentName]) }}

**{{ __('fees.mail.due.due') }}:** {{ $due }}<br>
**{{ __('fees.mail.due.overdue') }}:** {{ $overdue }}<br>
**{{ __('fees.mail.due.oldest') }}:** {{ $oldestDueDate }}

<x-mail::button :url="$loginUrl">
{{ __('fees.mail.action') }}
</x-mail::button>

{{ __('mail.regards') }}<br>
{{ $school }}
</x-mail::message>
