@extends('pdf.layout')
@use('App\Services\Pdf\PdfFormat', 'F')

@php
    $components = array_values(array_filter(
        ['written', 'mcq', 'practical', 'viva', 'assignment', 'attendance'],
        fn (string $component): bool => collect($data['subjects'])->contains(fn (array $row): bool => ($row['components'][$component] ?? null) !== null),
    ));
    $position = $data['section_position'] ?? null;
@endphp

@section('title', __('pdf.marksheet.title').' — '.F::name($data['exam']))

@section('content')
    @if ($data['status'] !== 'published')
        <div class="banner">{{ __('pdf.marksheet.not_published') }}</div>
    @endif

    <table class="info">
        <tr>
            <td class="key">{{ __('pdf.student_name') }}</td><td><b>{{ F::name($data['student']) }}</b></td>
            <td class="key">{{ __('pdf.student_id') }}</td><td>{{ $data['student']['student_uid'] }}</td>
        </tr>
        <tr>
            <td class="key">{{ __('pdf.class') }}</td><td>{{ F::name($data['class']) }}</td>
            <td class="key">{{ __('pdf.section') }}</td><td>{{ $data['section']['name'] }}</td>
        </tr>
        <tr>
            <td class="key">{{ __('pdf.roll') }}</td><td>{{ F::number($data['roll_no']) }}</td>
            <td class="key">{{ __('pdf.session') }}</td><td>{{ $data['academic_session']['name'] }}</td>
        </tr>
        @if ($data['group'] !== null)
            <tr><td class="key">{{ __('pdf.group') }}</td><td>{{ F::name($data['group']) }}</td><td></td><td></td></tr>
        @endif
    </table>

    <table class="grid" style="margin-top: 8px;">
        <thead>
            <tr>
                <th>{{ __('pdf.marksheet.subject') }}</th>
                <th class="right">{{ __('pdf.marksheet.full_marks') }}</th>
                @foreach ($components as $component)
                    <th class="right">{{ __('pdf.marksheet.components.'.$component) }}</th>
                @endforeach
                <th class="right">{{ __('pdf.total') }}</th>
                <th class="center">{{ __('pdf.marksheet.grade') }}</th>
                <th class="right">{{ __('pdf.marksheet.grade_point') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($data['subjects'] as $row)
                <tr>
                    <td>{{ F::name($row['subject']) }}@if ($row['is_optional']) *@endif</td>
                    <td class="right">{{ F::number($row['full_marks']) }}</td>
                    @foreach ($components as $component)
                        <td class="right">{{ F::number($row['components'][$component]) }}</td>
                    @endforeach
                    <td class="right">{{ $row['is_absent'] ? __('pdf.marksheet.absent') : F::number($row['total_marks']) }}</td>
                    <td class="center">{{ $row['grade'] ?? '—' }}</td>
                    <td class="right">{{ F::number($row['grade_point']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if (collect($data['subjects'])->contains('is_optional', true))
        <div class="muted">* {{ __('pdf.marksheet.optional') }}</div>
    @endif

    <table class="grid" style="margin-top: 10px;">
        <tr>
            <th>{{ __('pdf.marksheet.total_marks') }}</th>
            <th>{{ __('pdf.marksheet.gpa') }}</th>
            <th>{{ __('pdf.marksheet.grade') }}</th>
            <th>{{ __('pdf.marksheet.result') }}</th>
            <th>{{ __('pdf.marksheet.class_position') }}</th>
            <th>{{ __('pdf.marksheet.section_position') }}</th>
        </tr>
        <tr>
            <td class="center">{{ F::number($data['total_marks']) }}</td>
            <td class="center">{{ F::number($data['gpa']) }}</td>
            <td class="center">{{ $data['grade'] ?? '—' }}</td>
            <td class="center"><b>{{ __('pdf.marksheet.outcomes.'.$data['result_status']) }}</b></td>
            <td class="center">{{ F::number($data['class_position']) }}</td>
            <td class="center">{{ F::number($position) }}</td>
        </tr>
    </table>

    <table class="sign">
        <tr>
            <td><div class="line">{{ __('pdf.sign.class_teacher') }}</div></td>
            <td><div class="line">{{ __('pdf.sign.guardian') }}</div></td>
            <td><div class="line">{{ __('pdf.sign.principal') }}</div></td>
        </tr>
    </table>
@endsection
