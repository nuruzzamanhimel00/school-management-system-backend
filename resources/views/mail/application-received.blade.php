<x-mail::message :school="$school" :eyebrow="__('mail.eyebrows.application_received')" tone="info">
# {{ __('website.mail.application.title') }}

{{ __('website.mail.application.intro', ['school' => $school]) }}

<x-mail::table>
| | |
|:--|:--|
| **{{ __('website.mail.application.number') }}** | {{ $applicationNo }} |
| **{{ __('website.mail.application.code') }}** | **{{ $trackingCode }}** |
| **{{ __('website.mail.application.circular') }}** | {{ $circularTitle }} |
| **{{ __('website.mail.application.class') }}** | {{ $className }} |
</x-mail::table>

<x-mail::panel>
{{ __('website.mail.application.keep') }}
</x-mail::panel>

<div class="signoff">
{{ __('mail.regards') }}<br>
<strong>{{ $school }}</strong>
</div>
</x-mail::message>
