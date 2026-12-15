<x-mail::message :school="$school" :eyebrow="__('mail.eyebrows.payment_confirmation')" tone="success">
# {{ __('fees.mail.payment.title') }}

{{ __('fees.mail.payment.intro', ['name' => $studentName]) }}

<x-mail::table>
| | |
|:--|:--|
| **{{ __('fees.mail.payment.receipt') }}** | {{ $receiptNo }} |
| **{{ __('fees.mail.payment.amount') }}** | **{{ $amount }}** |
| **{{ __('fees.mail.payment.date') }}** | {{ $paymentDate }} |
| **{{ __('fees.mail.payment.method') }}** | {{ $method }} |
| **{{ __('fees.mail.payment.due') }}** | {{ $due }} |
</x-mail::table>

<x-mail::button :url="$loginUrl">
{{ __('fees.mail.action') }}
</x-mail::button>

<div class="signoff">
{{ __('mail.regards') }}<br>
<strong>{{ $school }}</strong>
</div>
</x-mail::message>
