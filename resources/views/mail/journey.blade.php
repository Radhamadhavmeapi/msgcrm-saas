<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><meta name="color-scheme" content="light"></head>
<body style="margin:0;padding:24px 12px;background:#f3f6f4;font-family:-apple-system,Segoe UI,Roboto,Arial,sans-serif;color:#1f2937;font-size:15px;line-height:1.6">
<div style="max-width:560px;margin:0 auto">
  <div style="padding:4px 4px 16px"><img src="{{ $logo }}" alt="MsgCRM" width="140" style="display:block;width:140px;height:auto;border:0"></div>
  <div style="background:#ffffff;border-radius:12px;padding:28px 28px 24px;border:1px solid #e5ebe7">
@foreach (preg_split("/\n{2,}/", trim($text)) as $para)
    <p style="margin:0 0 14px">{!! nl2br(preg_replace('#(https?://[^\s<]+)#', '<a href="$1" style="color:#15803d">$1</a>', e($para))) !!}</p>
@endforeach
@if ($button && $url)
    <p style="margin:22px 0 4px"><a href="{{ $url }}" style="display:inline-block;background:#16a34a;color:#ffffff;text-decoration:none;font-weight:600;padding:12px 22px;border-radius:8px">{{ $button }}</a></p>
@endif
@unless (str_contains($text, 'Team MsgCRM'))
    <p style="margin:22px 0 0;color:#475569">Team MsgCRM</p>
@endunless
  </div>
  <div style="padding:16px 8px;color:#64748b;font-size:12px;line-height:1.5;text-align:center">
    {{ $footer }}<br>
    You get this e-mail because you signed up for or asked about MsgCRM.
    <a href="{{ $unsubscribe }}" style="color:#64748b">Unsubscribe</a>
  </div>
</div>
</body></html>
