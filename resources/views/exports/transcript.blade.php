<!doctype html>
<html><head><meta charset="utf-8"><title>{{ $title }}</title>
<style>
  body { font-family: 'DejaVu Sans', sans-serif; font-size: 10.5px; color: #202123; }
  h1 { font-size: 16px; margin: 0 0 2px; }
  .muted { color: #6b7280; }
  .msg { margin: 6px 0; padding: 6px 9px; border-radius: 8px; max-width: 78%; page-break-inside: avoid; }
  .in { background: #f3f4f6; }
  .out { background: #dcfce7; margin-left: auto; }
  .meta { font-size: 8.5px; color: #6b7280; margin-bottom: 2px; }
  .text { white-space: pre-wrap; word-wrap: break-word; }
  table.head { width: 100%; margin-bottom: 10px; border-bottom: 1px solid #e5e7eb; padding-bottom: 6px; }
</style></head>
<body>
<table class="head"><tr>
  <td><h1>{{ $title }}</h1><div class="muted">+{{ $c->phone }} · {{ __('Number') }}: {{ $c->number?->name ?: '+'.$c->number?->phone }} · {{ count($rows) }} {{ __('messages') }}</div></td>
  <td style="text-align:right">@if($logo)<img src="{{ $logo }}" style="height:22px;width:auto">@else<strong>{{ $appName }}</strong>@endif</td>
</tr></table>
@foreach($rows as [$time, $who, $type, $text, $dir])
<div class="msg {{ $dir === 'in' ? 'in' : 'out' }}">
  <div class="meta">{{ $who }} · {{ $time }}</div>
  <div class="text">{{ $text }}</div>
</div>
@endforeach
<p class="muted" style="margin-top:14px;font-size:8.5px">{{ __('Exported on :date', ['date' => \App\Support\Time::full(now())]) }}</p>
</body></html>
