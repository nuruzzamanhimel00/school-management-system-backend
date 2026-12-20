@use('App\Services\Pdf\PdfFormat', 'F')
@php
    $title = F::isBn() && ($data['title_bn'] ?? '') !== '' ? $data['title_bn'] : $data['title'];
    $body = F::isBn() && ($data['body_bn'] ?? '') !== '' ? $data['body_bn'] : $data['body'];
    // A long wording gets smaller type and less air, so the sheet stays one page.
    $long = mb_strlen($body) > 450 || $data['status'] === 'revoked';
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        body { font-family: hindsiliguri; color: #0c1028; }
        .frame { border: 1.1mm solid #173258; padding: 1.6mm; }
        .inner { border: 0.3mm solid #c24100; padding: {{ $long ? '4mm 18mm 3mm' : '10mm 18mm 8mm' }}; text-align: center; }
        .institution { font-size: 22pt; font-weight: bold; color: #173258; margin-top: 3mm; }
        .muted { color: #4b5066; font-size: 10pt; }
        .body { font-size: {{ $long ? '11pt' : '13.5pt' }}; line-height: {{ $long ? '1.7' : '2' }}; text-align: center; margin-top: {{ $long ? '4mm' : '8mm' }}; }
        .banner { border: 0.6mm solid #c81e1e; color: #c81e1e; text-align: center; font-weight: bold; font-size: 14pt; padding: {{ $long ? '1px' : '4px' }}; margin-top: {{ $long ? '2mm' : '4mm' }}; }
        table { width: 100%; border-collapse: collapse; }
        td { font-size: 10.5pt; }
        .rule { border-bottom: 0.3mm solid #c24100; }
        .line { border-top: 0.3mm solid #173258; padding-top: 4px; text-align: center; }
    </style>
</head>
<body>
    <watermarkimage src="{{ $watermark }}" alpha="0.05" size="95,96" />
    <div class="frame">
        <div class="inner">
            <img src="{{ $logo }}" style="height: {{ $long ? '15mm' : '24mm' }}; max-width: 100mm;" alt="">
            <div class="institution">{{ F::name($institution) }}</div>
            <div class="muted">{{ $institution['address'] }}</div>
            <div class="muted">{{ implode(' · ', array_filter([$institution['phone'], $institution['email']])) }}</div>

            <table style="margin-top: {{ $long ? '3mm' : '7mm' }};">
                <tr>
                    <td style="width: 18%;"></td>
                    <td class="rule" style="width: 10%;"></td>
                    <td rowspan="2" style="text-align: center; vertical-align: middle; font-size: 24pt; font-weight: bold; color: #c24100;">{{ F::isBn() ? $title : mb_strtoupper($title) }}</td>
                    <td class="rule" style="width: 10%;"></td>
                    <td style="width: 18%;"></td>
                </tr>
                <tr><td></td><td></td><td></td><td></td></tr>
            </table>

            <table style="margin-top: {{ $long ? '2mm' : '4mm' }};">
                <tr>
                    <td style="text-align: left;">{{ __('pdf.certificate.number') }}: <b>{{ $data['certificate_no'] }}</b></td>
                    <td style="text-align: right;">{{ __('pdf.date') }}: <b>{{ F::date($data['issued_date']) }}</b></td>
                </tr>
            </table>

            @if ($data['status'] === 'revoked')
                <div class="banner">{{ __('pdf.certificate.revoked') }}</div>
            @endif

            <div class="body">{!! nl2br(e($body)) !!}</div>

            <table style="margin-top: {{ $long ? '8mm' : '20mm' }};">
                <tr>
                    <td style="width: 68%;"></td>
                    <td class="line"><b>{{ $data['signatory_title'] }}</b><br><span class="muted">{{ F::name($institution) }}</span></td>
                </tr>
            </table>
        </div>
    </div>
</body>
</html>
