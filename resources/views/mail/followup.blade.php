<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"></head>
<body style="margin:0;padding:24px;background:#f6f7f9;font-family:-apple-system,Segoe UI,Roboto,Arial,sans-serif;color:#1f2937;font-size:15px;line-height:1.6">
<div style="max-width:560px;margin:0 auto;background:#fff;border-radius:10px;padding:28px">
@foreach (preg_split("/\n{2,}/", trim($text)) as $para)
<p style="margin:0 0 14px">{!! nl2br(preg_replace('#(https?://[^\s<]+)#', '<a href="$1" style="color:#15803d">$1</a>', e($para))) !!}</p>
@endforeach
</div>
</body></html>
