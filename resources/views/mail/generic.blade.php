<x-mail::message :school="$school" :eyebrow="__('mail.eyebrows.generic')" tone="brand">
@if (filled($subjectLine))
# {{ $subjectLine }}
@endif

<x-mail::panel>
{!! nl2br(e($body)) !!}
</x-mail::panel>

<div class="signoff">
{{ __('mail.regards') }}<br>
<strong>{{ $school }}</strong>
</div>
</x-mail::message>
