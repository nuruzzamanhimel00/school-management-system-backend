@extends('pdf.layout')
@use('App\Services\Pdf\PdfFormat', 'F')

@section('title', __('pdf.payslip.title').' — '.F::month($data['month']))

@section('content')
    <table class="info">
        <tr>
            <td class="key">{{ __('pdf.payslip.teacher') }}</td><td><b>{{ F::name($data['teacher']) }}</b></td>
            <td class="key">{{ __('pdf.payslip.employee_id') }}</td><td>{{ $data['teacher']['employee_id'] }}</td>
        </tr>
        <tr>
            <td class="key">{{ __('pdf.designation') }}</td><td>{{ $data['teacher']['designation'] }}</td>
            <td class="key">{{ __('pdf.status') }}</td><td>{{ __('pdf.payslip.statuses.'.$data['status']) }}</td>
        </tr>
    </table>

    <table class="grid" style="margin-top: 10px;">
        <thead>
            <tr><th>{{ __('pdf.description') }}</th><th class="right">{{ __('pdf.amount') }}</th></tr>
        </thead>
        <tbody>
            @foreach (['basic', 'house_rent', 'medical', 'other_allowance', 'bonus', 'festival_bonus'] as $field)
                <tr><td>{{ __('pdf.payslip.'.$field) }}</td><td class="right">{{ F::money($data[$field]) }}</td></tr>
            @endforeach
            <tr><td><b>{{ __('pdf.payslip.gross') }}</b></td><td class="right"><b>{{ F::money($data['gross']) }}</b></td></tr>
            <tr><td>{{ __('pdf.payslip.deduction') }}</td><td class="right">{{ F::money($data['deduction']) }}</td></tr>
            <tr><td><b>{{ __('pdf.payslip.net') }}</b></td><td class="right"><b>{{ F::money($data['net']) }}</b></td></tr>
            <tr><td>{{ __('pdf.payslip.paid') }}</td><td class="right">{{ F::money($data['paid_total']) }}</td></tr>
            <tr><td>{{ __('pdf.payslip.due') }}</td><td class="right">{{ F::money($data['due_total']) }}</td></tr>
        </tbody>
    </table>

    @if (count($data['adjustments']) > 0)
        <h3>{{ __('pdf.payslip.adjustments') }}</h3>
        <table class="grid">
            <tr><th>{{ __('pdf.payslip.type') }}</th><th>{{ __('pdf.description') }}</th><th class="right">{{ __('pdf.amount') }}</th></tr>
            @foreach ($data['adjustments'] as $adjustment)
                <tr>
                    <td>{{ __('pdf.payslip.adjustment_types.'.$adjustment['type']) }}</td>
                    <td>{{ $adjustment['reason'] }}</td>
                    <td class="right">{{ F::money($adjustment['amount']) }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    @if (count($data['payments']) > 0)
        <h3>{{ __('pdf.payslip.payments') }}</h3>
        <table class="grid">
            <tr><th>{{ __('pdf.date') }}</th><th>{{ __('pdf.receipt.method') }}</th><th>{{ __('pdf.receipt.reference') }}</th><th class="right">{{ __('pdf.amount') }}</th></tr>
            @foreach ($data['payments'] as $payment)
                <tr>
                    <td>{{ F::date($payment['payment_date']) }}</td>
                    <td>{{ __('fees.method.'.$payment['method']) }}</td>
                    <td>{{ $payment['reference'] ?? '—' }}</td>
                    <td class="right">{{ F::money($payment['amount']) }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    <table class="sign">
        <tr>
            <td><div class="line">{{ __('pdf.sign.employee') }}</div></td>
            <td></td>
            <td><div class="line">{{ __('pdf.sign.authority') }}</div></td>
        </tr>
    </table>
@endsection
