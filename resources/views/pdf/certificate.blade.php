@use('App\Services\Pdf\PdfFormat', 'F')
@php
    $title = F::isBn() && ($data['title_bn'] ?? '') !== '' ? $data['title_bn'] : $data['title'];
    $body = F::isBn() && ($data['body_bn'] ?? '') !== '' ? $data['body_bn'] : $data['body'];
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        body { font-family: hindsiliguri; color: #111827; }
        .frame { border: 3px solid #1f2937; padding: 4px; }
        .inner { border: 1px solid #1f2937; padding: 22px 40px 28px; }
        .center { text-align: center; }
        .institution { font-size: 22pt; font-weight: bold; }
        .muted { color: #4b5563; font-size: 10pt; }
        .title { font-size: 20pt; font-weight: bold; margin: 18px 0 6px; }
        .body { font-size: 13pt; line-height: 1.9; text-align: justify; margin-top: 18px; }
        .banner { border: 2px solid #b91c1c; color: #b91c1c; text-align: center; font-weight: bold; font-size: 14pt; padding: 4px; margin-top: 10px; }
        table { width: 100%; border-collapse: collapse; }
        td { font-size: 10.5pt; }
        .line { border-top: 0.8px solid #111827; padding-top: 4px; text-align: center; }
    </style>
</head>
<body>
    <div class="frame">
        <div class="inner">
            <div class="center">
                <div class="institution">{{ F::name($institution) }}</div>
                <div class="muted">{{ $institution['address'] }}</div>
                <div class="muted">{{ implode(' · ', array_filter([$institution['phone'], $institution['email']])) }}</div>
                <div class="title">{{ $title }}</div>
            </div>

            @if ($data['status'] === 'revoked')
                <div class="banner">{{ __('pdf.certificate.revoked') }}</div>
            @endif

            <table style="margin-top: 14px;">
                <tr>
                    <td>{{ __('pdf.certificate.number') }}: {{ $data['certificate_no'] }}</td>
                    <td style="text-align: right;">{{ __('pdf.date') }}: {{ F::date($data['issued_date']) }}</td>
                </tr>
            </table>

            <div class="body">{!! nl2br(e($body)) !!}</div>

            <table style="margin-top: 62px;">
                <tr>
                    <td style="width: 64%;"></td>
                    <td class="line">{{ $data['signatory_title'] }}<br>{{ F::name($institution) }}</td>
                </tr>
            </table>
        </div>
    </div>
</body>
</html>
