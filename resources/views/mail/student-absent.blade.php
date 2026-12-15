<x-mail::message :school="$school" :eyebrow="__('mail.eyebrows.student_absent')" tone="danger">
# {{ __('mail.student_absent.title') }}

<x-mail::panel>
{{ __('mail.student_absent.body', ['name' => $studentName, 'date' => $date, 'class' => $className, 'section' => $sectionName]) }}
</x-mail::panel>

<x-mail::table>
| | |
|:--|:--|
| **{{ __('mail.admission_confirmation.class') }}** | {{ $className }} |
| **{{ __('mail.admission_confirmation.section') }}** | {{ $sectionName }} |
| **{{ __('fees.mail.payment.date') }}** | {{ $date }} |
</x-mail::table>

{{ __('mail.student_absent.outro') }}

<div class="signoff">
{{ __('mail.regards') }}<br>
<strong>{{ $school }}</strong>
</div>
</x-mail::message>
