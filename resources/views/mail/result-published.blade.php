<x-mail::message :school="$school" :eyebrow="__('mail.eyebrows.result_published')" tone="success">
# {{ __('results.mail.title', ['exam' => $examName]) }}

{{ __('results.mail.intro', ['name' => $studentName]) }}

<x-mail::table>
| | |
|:--|:--|
| **{{ __('results.mail.status') }}** | **{{ $outcome }}** |
| **{{ __('results.mail.gpa') }}** | {{ $gpa }} |
| **{{ __('results.mail.grade') }}** | {{ $grade }} |
@if ($classPosition !== null)
| **{{ __('results.mail.position') }}** | {{ $classPosition }} |
@endif
</x-mail::table>

<x-mail::button :url="$loginUrl">
{{ __('results.mail.action') }}
</x-mail::button>

<div class="signoff">
{{ __('mail.regards') }}<br>
<strong>{{ $school }}</strong>
</div>
</x-mail::message>
