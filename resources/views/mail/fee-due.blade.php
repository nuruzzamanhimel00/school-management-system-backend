<x-mail::message :school="$school" :eyebrow="__('mail.eyebrows.fee_due')" tone="warning">
# {{ __('fees.mail.due.title') }}

{{ __('fees.mail.due.intro', ['name' => $studentName]) }}

<x-mail::table>
| | |
|:--|:--|
| **{{ __('fees.mail.due.due') }}** | **{{ $due }}** |
| **{{ __('fees.mail.due.overdue') }}** | {{ $overdue }} |
| **{{ __('fees.mail.due.oldest') }}** | {{ $oldestDueDate }} |
</x-mail::table>

<x-mail::button :url="$loginUrl">
{{ __('fees.mail.action') }}
</x-mail::button>

<div class="signoff">
{{ __('mail.regards') }}<br>
<strong>{{ $school }}</strong>
</div>
</x-mail::message>
