<x-mail::message :school="$school" :eyebrow="__('mail.eyebrows.admission_confirmation')" tone="success">
# {{ __('mail.admission_confirmation.title', ['name' => $studentName]) }}

{{ __('mail.admission_confirmation.intro', ['school' => $school]) }}

<x-mail::table>
| | |
|:--|:--|
| **{{ __('mail.admission_confirmation.student_id') }}** | {{ $studentUid }} |
| **{{ __('mail.admission_confirmation.admission_no') }}** | {{ $admissionNo }} |
| **{{ __('mail.admission_confirmation.class') }}** | {{ $className }} |
| **{{ __('mail.admission_confirmation.section') }}** | {{ $sectionName }} |
@if ($rollNo !== null)
| **{{ __('mail.admission_confirmation.roll') }}** | {{ $rollNo }} |
@endif
| **{{ __('mail.admission_confirmation.session') }}** | {{ $sessionName }} |
</x-mail::table>

<div class="signoff">
{{ __('mail.regards') }}<br>
<strong>{{ $school }}</strong>
</div>
</x-mail::message>
