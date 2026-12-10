@extends('pdf.layout')
@use('App\Services\Pdf\PdfFormat', 'F')

@section('title', $report->title)

@section('content')
    @if (count($report->filters) > 0)
        <div class="muted center">
            @foreach ($report->filters as $filter)
                {{ $filter['label'] }}: {{ $filter['value'] }}@if (! $loop->last) · @endif
            @endforeach
        </div>
    @endif

    <table class="grid" style="margin-top: 8px; font-size: 9pt;">
        <thead>
            <tr>
                @foreach ($report->columns as $column)
                    <th class="{{ $column['type'] === 'text' ? '' : 'right' }}">{{ $column['label'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($report->rows as $row)
                <tr>
                    @foreach ($report->columns as $column)
                        @php $value = $row[$column['key']] ?? null; @endphp
                        <td class="{{ $column['type'] === 'text' ? '' : 'right' }}">{{ match (true) {
                            $value === null || $value === '' => '—',
                            $column['type'] === 'money' => F::money($value),
                            $column['type'] === 'text' => $value,
                            default => F::number($value),
                        } }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($report->columns) }}" class="center">{{ __('reports.empty') }}</td></tr>
            @endforelse
        </tbody>
    </table>

    @if (count($report->summary) > 0)
        <table class="grid" style="margin-top: 10px; width: 50%;">
            @foreach ($report->summary as $item)
                <tr>
                    <td>{{ $item['label'] }}</td>
                    <td class="right"><b>{{ $item['type'] === 'money' ? F::money($item['value']) : F::number($item['value']) }}</b></td>
                </tr>
            @endforeach
        </table>
    @endif
@endsection
