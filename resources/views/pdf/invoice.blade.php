@extends('pdf.layout')
@use('App\Services\Pdf\PdfFormat', 'F')

@section('title', __('pdf.invoice.title'))

@section('content')
    @if ($data['status'] === 'cancelled')
        <div class="banner">{{ __('pdf.invoice.cancelled') }}</div>
    @endif

    <table class="info">
        <tr>
            <td class="key">{{ __('pdf.invoice.number') }}</td><td><b>{{ $data['invoice_no'] }}</b></td>
            <td class="key">{{ __('pdf.invoice.month') }}</td><td>{{ F::month($data['billing_month']) }}</td>
        </tr>
        <tr>
            <td class="key">{{ __('pdf.invoice.issue_date') }}</td><td>{{ F::date($data['issue_date']) }}</td>
            <td class="key">{{ __('pdf.invoice.due_date') }}</td><td>{{ F::date($data['due_date']) }}</td>
        </tr>
        <tr>
            <td class="key">{{ __('pdf.student_name') }}</td><td>{{ F::name($data['student']) }}</td>
            <td class="key">{{ __('pdf.student_id') }}</td><td>{{ $data['student']['student_uid'] }}</td>
        </tr>
        <tr>
            <td class="key">{{ __('pdf.class') }}</td><td>{{ F::name($data['class']) }} @if ($data['section']) ({{ $data['section']['name'] }}) @endif</td>
            <td class="key">{{ __('pdf.roll') }}</td><td>{{ F::number($data['roll_no']) }}</td>
        </tr>
    </table>

    <table class="grid" style="margin-top: 10px;">
        <thead>
            <tr>
                <th>{{ __('pdf.invoice.fee_type') }}</th>
                <th class="right">{{ __('pdf.amount') }}</th>
                <th class="right">{{ __('pdf.invoice.discount') }}</th>
                <th class="right">{{ __('pdf.invoice.fine') }}</th>
                <th class="right">{{ __('pdf.invoice.net') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($data['items'] as $item)
                <tr>
                    <td>{{ F::name($item['fee_type'] ?? null) }}@if (! empty($item['description']))<br><span class="muted">{{ $item['description'] }}</span>@endif</td>
                    <td class="right">{{ F::money($item['amount']) }}</td>
                    <td class="right">{{ F::money($item['discount']) }}</td>
                    <td class="right">{{ F::money($item['fine']) }}</td>
                    <td class="right">{{ F::money($item['net']) }}</td>
                </tr>
            @endforeach
            <tr>
                <td class="right"><b>{{ __('pdf.total') }}</b></td>
                <td class="right">{{ F::money($data['subtotal']) }}</td>
                <td class="right">{{ F::money($data['discount_total']) }}</td>
                <td class="right">{{ F::money($data['fine_total']) }}</td>
                <td class="right"><b>{{ F::money($data['total']) }}</b></td>
            </tr>
            <tr>
                <td colspan="4" class="right">{{ __('pdf.invoice.paid') }}</td>
                <td class="right">{{ F::money($data['paid_total']) }}</td>
            </tr>
            <tr>
                <td colspan="4" class="right"><b>{{ __('pdf.invoice.due') }}</b></td>
                <td class="right"><b>{{ F::money($data['due_total']) }}</b></td>
            </tr>
        </tbody>
    </table>

    @if (! empty($data['notes']))
        <p class="muted">{{ $data['notes'] }}</p>
    @endif
@endsection
