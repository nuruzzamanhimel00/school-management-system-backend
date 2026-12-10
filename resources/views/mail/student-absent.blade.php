<x-mail::message>
# {{ __('mail.student_absent.title') }}

{{ __('mail.student_absent.body', ['name' => $studentName, 'date' => $date, 'class' => $className, 'section' => $sectionName]) }}

{{ __('mail.student_absent.outro') }}

{{ __('mail.regards') }}<br>
{{ $school }}
</x-mail::message>
