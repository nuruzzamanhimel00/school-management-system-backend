<x-mail::message>
# {{ __('website.mail.application.title') }}

{{ __('website.mail.application.intro', ['school' => $school]) }}

<x-mail::table>
| | |
|:--|:--|
| {{ __('website.mail.application.number') }} | {{ $applicationNo }} |
| {{ __('website.mail.application.code') }} | {{ $trackingCode }} |
| {{ __('website.mail.application.circular') }} | {{ $circularTitle }} |
| {{ __('website.mail.application.class') }} | {{ $className }} |
</x-mail::table>

{{ __('website.mail.application.keep') }}

{{ __('mail.regards') }}<br>
{{ $school }}
</x-mail::message>
