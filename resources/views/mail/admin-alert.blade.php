<x-mail::message>
{!! nl2br(e($intro)) !!}

@if (count($fields))
<table style="width:100%;border-collapse:collapse;margin:16px 0;font-size:14px;" cellpadding="0" cellspacing="0">
@foreach ($fields as $f)
<tr><td style="padding:6px 10px 6px 0;color:#64748b;vertical-align:top;white-space:nowrap;border-bottom:1px solid #edf2f7;">{{ $f[0] }}</td><td style="padding:6px 0;vertical-align:top;border-bottom:1px solid #edf2f7;">@if (! empty($f[2]))<a href="{{ $f[2] }}">{{ $f[1] }}</a>@else{!! nl2br(e($f[1])) !!}@endif</td></tr>
@endforeach
</table>
@endif

@if ($link)
<x-mail::button :url="$link">
Open in admin
</x-mail::button>
@endif
</x-mail::message>
