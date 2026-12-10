@extends('pdf.layout')
@use('App\Services\Pdf\PdfFormat', 'F')

@php
    $payment = $data['payment'];
    $student = $data['student'];
@endphp

@section('title', __('pdf.receipt.title'))

@section('content')
    <table class="info">
        <tr>
            <td class="key">{{ __('pdf.receipt.number') }}</td><td><b>{{ $payment['receipt_no'] ?? '—' }}</b></td>
            <td class="key">{{ __('pdf.date') }}</td><td>{{ F::date($payment['payment_date']) }}</td>
        </tr>
        <tr>
            <td class="key">{{ __('pdf.student_name') }}</td><td>{{ F::name($student) }}</td>
            <td class="key">{{ __('pdf.student_id') }}</td><td>{{ $student['student_uid'] }}</td>
        </tr>
        <tr>
            <td class="key">{{ __('pdf.class') }}</td><td>{{ F::name($student['class']) }} @if ($student['section']) ({{ $student['section']['name'] }}) @endif</td>
            <td class="key">{{ __('pdf.roll') }}</td><td>{{ F::number($student['roll_no']) }}</td>
        </tr>
        <tr>
            <td class="key">{{ __('pdf.receipt.method') }}</td><td>{{ __('fees.method.'.$payment['method']) }}</td>
            <td class="key">{{ __('pdf.receipt.reference') }}</td><td>{{ $payment['transaction_ref'] ?? $payment['bank_name'] ?? '—' }}</td>
        </tr>
    </table>

    <table class="grid" style="margin-top: 10px;">
        <thead>
            <tr>
                <th>{{ __('pdf.invoice.number') }}</th>
                <th>{{ __('pdf.invoice.month') }}</th>
                <th>{{ __('pdf.description') }}</th>
                <th class="right">{{ __('pdf.amount') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($data['lines'] as $line)
                <tr>
                    <td>{{ $line['invoice_no'] }}</td>
                    <td>{{ F::month($line['billing_month']) }}</td>
                    <td>{{ $line['description'] }}</td>
                    <td class="right">{{ F::money($line['amount']) }}</td>
                </tr>
            @endforeach
            @if ((float) $payment['advance_amount'] > 0)
                <tr>
                    <td colspan="3">{{ __('pdf.receipt.advance') }}</td>
                    <td class="right">{{ F::money($payment['advance_amount']) }}</td>
                </tr>
            @endif
            <tr>
                <td colspan="3" class="right"><b>{{ __('pdf.receipt.total_paid') }}</b></td>
                <td class="right"><b>{{ F::money($payment['amount']) }}</b></td>
            </tr>
            @if ((float) $payment['refunded_amount'] > 0)
                <tr>
                    <td colspan="3" class="right">{{ __('pdf.receipt.refunded') }}</td>
                    <td class="right">{{ F::money($payment['refunded_amount']) }}</td>
                </tr>
            @endif
            <tr>
                <td colspan="3" class="right">{{ __('pdf.receipt.balance_due') }}</td>
                <td class="right">{{ F::money($data['balance_due']) }}</td>
            </tr>
        </tbody>
    </table>

    <table class="sign">
        <tr>
            <td><div class="line">{{ __('pdf.sign.payer') }}</div></td>
            <td></td>
            <td>
                <div class="line">{{ __('pdf.sign.received_by') }}</div>
                @if ($payment['received_by'])<div>{{ $payment['received_by']['name'] }}</div>@endif
            </td>
        </tr>
    </table>
@endsection
