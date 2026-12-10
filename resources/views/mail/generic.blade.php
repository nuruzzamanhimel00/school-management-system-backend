<x-mail::message>
{!! nl2br(e($body)) !!}

{{ __('mail.regards') }}<br>
{{ $school }}
</x-mail::message>
