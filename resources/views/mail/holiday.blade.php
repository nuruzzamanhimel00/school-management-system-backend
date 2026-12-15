<x-mail::message :school="$school" :eyebrow="__('mail.eyebrows.holiday')" tone="warning">
# {{ $title }}

{{ __($action === 'updated' ? 'mail.holiday.intro_updated' : 'mail.holiday.intro_created', ['school' => $school]) }}

<x-mail::table>
| | |
|:--|:--|
| **{{ __('mail.holiday.type') }}** | {{ $typeLabel }} |
| **{{ __('mail.holiday.starts') }}** | {{ $startDate }} |
| **{{ __('mail.holiday.ends') }}** | {{ $endDate }} |
| **{{ __('mail.holiday.days') }}** | {{ $days }} |
@if ($sessionName !== '')
| **{{ __('mail.holiday.session') }}** | {{ $sessionName }} |
@endif
</x-mail::table>

@if (filled($description))
<x-mail::panel>
**{{ __('mail.holiday.description') }}:**<br>
{!! nl2br(e($description)) !!}
</x-mail::panel>
@endif

<x-mail::button :url="$portalUrl">
{{ __('mail.holiday.action') }}
</x-mail::button>

<div class="signoff">
{{ __('mail.regards') }}<br>
<strong>{{ $school }}</strong>
</div>
</x-mail::message>
