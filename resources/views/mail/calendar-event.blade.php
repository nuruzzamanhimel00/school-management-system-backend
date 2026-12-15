<x-mail::message :school="$school" :eyebrow="__('mail.eyebrows.calendar_event')" tone="brand">
# {{ $title }}

{{ __($action === 'updated' ? 'mail.calendar_event.intro_updated' : 'mail.calendar_event.intro_created', ['school' => $school]) }}

<x-mail::table>
| | |
|:--|:--|
| **{{ __('mail.calendar_event.type') }}** | {{ $typeLabel }} |
| **{{ __('mail.calendar_event.starts') }}** | {{ $startDate }} |
@if ($endDate)
| **{{ __('mail.calendar_event.ends') }}** | {{ $endDate }} |
@endif
@if ($sessionName !== '')
| **{{ __('mail.calendar_event.session') }}** | {{ $sessionName }} |
@endif
</x-mail::table>

@if (filled($description))
<x-mail::panel>
**{{ __('mail.calendar_event.description') }}:**<br>
{!! nl2br(e($description)) !!}
</x-mail::panel>
@endif

<x-mail::button :url="$portalUrl">
{{ __('mail.calendar_event.action') }}
</x-mail::button>

<div class="signoff">
{{ __('mail.regards') }}<br>
<strong>{{ $school }}</strong>
</div>
</x-mail::message>
