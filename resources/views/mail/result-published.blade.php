<x-mail::message>
# {{ __('results.mail.title', ['exam' => $examName]) }}

{{ __('results.mail.intro', ['name' => $studentName]) }}

**{{ __('results.mail.gpa') }}:** {{ $gpa }}<br>
**{{ __('results.mail.grade') }}:** {{ $grade }}<br>
**{{ __('results.mail.status') }}:** {{ $outcome }}
@if ($classPosition !== null)
<br>**{{ __('results.mail.position') }}:** {{ $classPosition }}
@endif

<x-mail::button :url="$loginUrl">
{{ __('results.mail.action') }}
</x-mail::button>

{{ __('mail.regards') }}<br>
{{ $school }}
</x-mail::message>
