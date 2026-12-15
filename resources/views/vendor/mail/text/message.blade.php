@props([
    'school' => null,
    'eyebrow' => null,
    'tone' => 'brand',
])
@php
    $brandName = filled($school) ? $school : config('app.name');
    $portalUrl = config('app.frontend_url') ?: config('app.url');
@endphp
<x-mail::layout>
{{-- Header --}}
<x-slot:header>
<x-mail::header :url="$portalUrl">
{{ $brandName }}
</x-mail::header>
</x-slot:header>

{{-- Body --}}
@if (filled($eyebrow))
[{{ $eyebrow }}]

@endif
{{ $slot }}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{{ $subcopy }}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Footer --}}
<x-slot:footer>
<x-mail::footer>
© {{ date('Y') }} {{ $brandName }}. {{ __('mail.footer_note', ['school' => $brandName]) }}
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
