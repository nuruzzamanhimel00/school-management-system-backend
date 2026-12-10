<x-mail::message>
# {{ __('exams.mail.title', ['exam' => $examName]) }}

{{ __('exams.mail.intro', ['name' => $studentName]) }}

<x-mail::table>
| {{ __('exams.mail.date') }} | {{ __('exams.mail.time') }} | {{ __('exams.mail.paper') }} | {{ __('exams.mail.room') }} |
|:--|:--|:--|:--|
@foreach ($papers as $paper)
| {{ $paper['date'] }} | {{ $paper['time'] }} | {{ $paper['subject'] }} | {{ $paper['room'] }} |
@endforeach
</x-mail::table>

{{ __('mail.regards') }}<br>
{{ $school }}
</x-mail::message>
