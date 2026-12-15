<x-mail::message :school="$school" :eyebrow="__('mail.eyebrows.exam_schedule')" tone="info">
# {{ __('exams.mail.title', ['exam' => $examName]) }}

{{ __('exams.mail.intro', ['name' => $studentName]) }}

<x-mail::table>
| {{ __('exams.mail.date') }} | {{ __('exams.mail.time') }} | {{ __('exams.mail.paper') }} | {{ __('exams.mail.room') }} |
|:--|:--|:--|:--|
@foreach ($papers as $paper)
| {{ $paper['date'] }} | {{ $paper['time'] }} | **{{ $paper['subject'] }}** | {{ $paper['room'] }} |
@endforeach
</x-mail::table>

<div class="signoff">
{{ __('mail.regards') }}<br>
<strong>{{ $school }}</strong>
</div>
</x-mail::message>
