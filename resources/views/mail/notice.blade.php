<x-mail::message>
# {{ $title }}

{!! nl2br(e($body)) !!}

{{ __('mail.regards') }}<br>
{{ $school }}
</x-mail::message>
