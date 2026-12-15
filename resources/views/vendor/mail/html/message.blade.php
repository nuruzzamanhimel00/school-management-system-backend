@props([
    'school' => null,
    'eyebrow' => null,
    'tone' => 'brand',
    'logo' => null,
])
@php
    $settingsBrand = null;
    $logoSrc = filled($logo) ? $logo : null;

    try {
        if (blank($school)) {
            $settings = app(\App\Support\SettingsRepository::class);
            $key = app()->getLocale() === 'bn' ? 'name_bn' : 'name';
            $settingsBrand = $settings->get('institution', $key) ?: $settings->get('institution', 'name');
        }

        if ($logoSrc === null) {
            $mailMessage = ($__mailMessage ?? null) instanceof \Illuminate\Mail\Message ? $__mailMessage : null;
            $logoSrc = app(\App\Support\InstitutionBranding::class)->emailLogoSrc($mailMessage);
        }
    } catch (\Throwable) {
        // Keep defaults if settings tables are unavailable (e.g. unit tests without migrations).
    }

    $brandName = filled($school) ? $school : (filled($settingsBrand) ? (string) $settingsBrand : config('app.name'));
    $portalUrl = config('app.frontend_url') ?: config('app.url');
    $toneClass = in_array($tone, ['brand', 'success', 'danger', 'warning', 'info'], true) ? "eyebrow-{$tone}" : 'eyebrow-brand';
@endphp
<x-mail::layout>
{{-- Header --}}
<x-slot:header>
<x-mail::header :url="$portalUrl" :logo="$logoSrc" :school="$brandName">
{{ $brandName }}
</x-mail::header>
</x-slot:header>

{{-- Body --}}
@if (filled($eyebrow))
<div class="eyebrow-wrap"><span class="eyebrow {{ $toneClass }}">{{ $eyebrow }}</span></div>
@endif

{!! $slot !!}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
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
