@use('App\Services\Pdf\PdfFormat', 'F')
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>@yield('title')</title>
    <style>
        body { font-family: hindsiliguri; font-size: 10pt; color: #111827; }
        h1 { font-size: 16pt; margin: 0; text-align: center; }
        h2 { font-size: 13pt; margin: 8px 0; text-align: center; }
        h3 { font-size: 11pt; margin: 12px 0 4px; }
        .muted { color: #4b5563; font-size: 9pt; }
        .center { text-align: center; }
        .right { text-align: right; }
        .header { border-bottom: 1.5px solid #111827; padding-bottom: 6px; text-align: center; }
        table { width: 100%; border-collapse: collapse; }
        table.grid th, table.grid td { border: 0.4px solid #6b7280; padding: 4px 5px; vertical-align: top; }
        table.grid th { background-color: #f3f4f6; font-weight: bold; }
        table.info td { padding: 2px 4px; vertical-align: top; }
        table.info td.key { color: #4b5563; width: 18%; }
        table.sign { margin-top: 48px; }
        table.sign td { width: 33%; text-align: center; padding: 0 18px; }
        .line { border-top: 0.6px solid #111827; padding-top: 3px; }
        .banner { border: 1.5px solid #b91c1c; color: #b91c1c; text-align: center; font-weight: bold; padding: 4px; margin: 8px 0; }
        .printed { margin-top: 14px; color: #6b7280; font-size: 8pt; text-align: right; }
    </style>
</head>
<body>
    <div class="header">
        <h1>{{ F::name($institution) }}</h1>
        @if ($institution['address'] !== '')
            <div class="muted">{{ $institution['address'] }}</div>
        @endif
        <div class="muted">{{ implode(' · ', array_filter([$institution['phone'], $institution['email']])) }}</div>
    </div>

    <h2>@yield('title')</h2>

    @yield('content')

    <div class="printed">{{ __('pdf.printed_on', ['date' => F::date(now()->toDateString())]) }}</div>
</body>
</html>
