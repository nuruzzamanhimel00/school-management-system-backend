<x-mail::message :school="$school" :eyebrow="__('mail.eyebrows.attendance_summary')" tone="info">
# {{ __('mail.greeting', ['name' => $guardianName]) }}

{{ __('mail.attendance_summary.intro', ['name' => $studentName, 'month' => $month]) }}

<x-mail::panel>
**{{ __('mail.attendance_summary.percentage') }}:** {{ $percentage }}%
</x-mail::panel>

<x-mail::table>
| | |
|:--|:--|
| **{{ __('mail.attendance_summary.present') }}** | {{ $counts['present'] ?? 0 }} |
| **{{ __('mail.attendance_summary.absent') }}** | {{ $counts['absent'] ?? 0 }} |
| **{{ __('mail.attendance_summary.late') }}** | {{ $counts['late'] ?? 0 }} |
| **{{ __('mail.attendance_summary.half_day') }}** | {{ $counts['half_day'] ?? 0 }} |
| **{{ __('mail.attendance_summary.leave') }}** | {{ $counts['leave'] ?? 0 }} |
| **{{ __('mail.attendance_summary.percentage') }}** | **{{ $percentage }}%** |
</x-mail::table>

<div class="signoff">
{{ __('mail.regards') }}<br>
<strong>{{ $school }}</strong>
</div>
</x-mail::message>
