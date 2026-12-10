<x-mail::message>
# {{ __('mail.admission_confirmation.title', ['name' => $studentName]) }}

{{ __('mail.admission_confirmation.intro', ['school' => $school]) }}

<x-mail::table>
| | |
|:--|:--|
| {{ __('mail.admission_confirmation.student_id') }} | {{ $studentUid }} |
| {{ __('mail.admission_confirmation.admission_no') }} | {{ $admissionNo }} |
| {{ __('mail.admission_confirmation.class') }} | {{ $className }} |
| {{ __('mail.admission_confirmation.section') }} | {{ $sectionName }} |
| {{ __('mail.admission_confirmation.roll') }} | {{ $rollNo }} |
| {{ __('mail.admission_confirmation.session') }} | {{ $sessionName }} |
</x-mail::table>

{{ __('mail.regards') }}<br>
{{ $school }}
</x-mail::message>
