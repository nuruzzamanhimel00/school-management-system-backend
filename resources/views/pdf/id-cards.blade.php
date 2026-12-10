@use('App\Services\Pdf\PdfFormat', 'F')
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('pdf.id_card.title') }}</title>
    <style>
        body { font-family: hindsiliguri; color: #111827; font-size: 8pt; }
        table.sheet { border-collapse: separate; border-spacing: 3mm; }
        td.card { width: 54mm; height: 85mm; border: 0.6px solid #1f2937; vertical-align: top; text-align: center; padding: 3mm 2mm; }
        .institution { font-weight: bold; font-size: 9pt; line-height: 1.2; }
        .kind { color: #1d4ed8; font-weight: bold; margin: 1mm 0 2mm; }
        .photo { width: 24mm; height: 29mm; border: 0.4px solid #9ca3af; }
        .noPhoto { color: #9ca3af; padding: 13mm 0; }
        .name { font-weight: bold; font-size: 10pt; margin-top: 2mm; }
        .signature { margin-top: 3mm; color: #4b5563; font-size: 7pt; }
    </style>
</head>
<body>
    @if (count($cards) === 0)
        <p>{{ __('pdf.id_card.empty') }}</p>
    @endif

    @foreach (array_chunk($cards, 9) as $page)
        @if (! $loop->first)
            <pagebreak />
        @endif
        <table class="sheet">
            @foreach (array_chunk($page, 3) as $row)
                <tr>
                    @foreach ($row as $card)
                        <td class="card">
                            <div class="institution">{{ F::name($institution) }}</div>
                            <div class="kind">{{ __('pdf.id_card.'.$kind) }}</div>

                            @if (isset($photos[$card['id']]))
                                <div><img class="photo" src="{{ $photos[$card['id']] }}" alt=""></div>
                            @else
                                <div class="noPhoto">{{ __('pdf.id_card.photo') }}</div>
                            @endif

                            <div class="name">{{ F::name($card) }}</div>
                            <div>{{ __('pdf.id_card.id') }}: <b>{{ $card['id_no'] }}</b></div>

                            @if ($kind === 'student')
                                @if ($card['class'] !== null)
                                    <div>{{ F::name($card['class']) }} · {{ $card['section']['name'] ?? '' }} · {{ __('pdf.roll') }} {{ F::number($card['roll_no']) }}</div>
                                @endif
                                @if ($card['session'] !== null)
                                    <div>{{ __('pdf.session') }}: {{ $card['session']['name'] }}</div>
                                @endif
                            @else
                                <div>{{ $card['designation'] }}</div>
                            @endif

                            @if (! empty($card['blood_group']))
                                <div>{{ __('pdf.id_card.blood_group') }}: {{ $card['blood_group'] }}</div>
                            @endif
                            @if (! empty($card['phone']))
                                <div>{{ __('pdf.id_card.phone') }}: {{ $card['phone'] }}</div>
                            @endif

                            <div class="signature">________________<br>{{ __('pdf.sign.principal') }}</div>
                        </td>
                    @endforeach
                    @for ($i = count($row); $i < 3; $i++)
                        <td style="width: 54mm;"></td>
                    @endfor
                </tr>
            @endforeach
        </table>
    @endforeach
</body>
</html>
