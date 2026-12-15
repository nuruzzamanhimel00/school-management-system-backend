@props(['url', 'logo' => null, 'school' => null])
<tr>
<td class="header" align="center">
<table cellpadding="0" cellspacing="0" role="presentation" style="margin: 0 auto;">
<tr>
<td class="header-card" align="center">
<table cellpadding="0" cellspacing="0" role="presentation" style="margin: 0 auto;">
@if (filled($logo))
<tr>
<td align="center" style="padding: 0 0 10px 0;">
<a href="{{ $url }}" class="header-logo-chip">
<img src="{{ $logo }}" alt="{{ filled($school) ? $school : trim(strip_tags((string) $slot)) }}" class="logo" />
</a>
</td>
</tr>
@endif
<tr>
<td align="center">
<a href="{{ $url }}" class="header-link">{!! $slot !!}</a>
<span class="header-accent"></span>
</td>
</tr>
</table>
</td>
</tr>
</table>
</td>
</tr>
