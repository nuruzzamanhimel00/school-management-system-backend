<x-mail::message>
# {{ __('fees.mail.payment.title') }}

{{ __('fees.mail.payment.intro', ['name' => $studentName]) }}

**{{ __('fees.mail.payment.receipt') }}:** {{ $receiptNo }}<br>
**{{ __('fees.mail.payment.amount') }}:** {{ $amount }}<br>
**{{ __('fees.mail.payment.date') }}:** {{ $paymentDate }}<br>
**{{ __('fees.mail.payment.method') }}:** {{ $method }}<br>
**{{ __('fees.mail.payment.due') }}:** {{ $due }}

<x-mail::button :url="$loginUrl">
{{ __('fees.mail.action') }}
</x-mail::button>

{{ __('mail.regards') }}<br>
{{ $school }}
</x-mail::message>
