@props(['url'])
@php($brand = app(\App\Support\Branding\Brand::class))
@php($logo = $brand->emailLogoUrl())
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
@if ($logo)
<img src="{{ $logo }}" class="logo" alt="{{ $brand->appName }}" style="height: 36px; width: auto; max-width: 220px;">
@else
{{ $brand->appName }}
@endif
</a>
</td>
</tr>
