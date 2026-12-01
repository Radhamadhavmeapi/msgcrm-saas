<!doctype html>
<html><head><meta charset="utf-8"><style>
body{font-family:'DejaVu Sans',sans-serif;font-size:10px;color:#1f2937}
h1{font-size:16px;margin:0} h2{font-size:12px;margin:16px 0 6px}
.muted{color:#6b7280}
table{width:100%;border-collapse:collapse;margin-bottom:6px}
th{background:#f3f4f6;text-align:left;padding:4px;font-size:9px}
td{padding:4px;border-bottom:1px solid #f3f4f6}
.r{text-align:right}
.kpi td{border:none;padding:2px 8px 2px 0}
</style></head><body>
@php($s = $a['summary'])
<h1>{{ __('Report') }}: {{ $ws->name }}</h1>
<p class="muted">{{ $from->toFormattedDateString() }} – {{ $to->toFormattedDateString() }}</p>
<table class="kpi"><tr>
<td>{{ __('Sent') }}: <b>{{ number_format($s['sent']) }}</b></td><td>{{ __('Received') }}: <b>{{ number_format($s['received']) }}</b></td>
<td>{{ __('Delivery rate') }}: <b>{{ $s['delivery_rate'] ?? '—' }}%</b></td><td>{{ __('Read rate') }}: <b>{{ $s['read_rate'] ?? '—' }}%</b></td>
<td>{{ __('Reply rate') }}: <b>{{ $s['reply_rate'] ?? '—' }}%</b></td><td>{{ __('New contacts') }}: <b>{{ number_format($s['new_contacts']) }}</b></td>
</tr></table>
@foreach ([
    'byNumber' => [__('Messages by number'), ['number' => __('Number'), 'sent' => __('Sent'), 'received' => __('Received'), 'failed' => __('Failed')]],
    'bySource' => [__('Messages by source'), ['source' => __('Source'), 'count' => __('Messages')]],
    'campaigns' => [__('Campaigns'), ['name' => __('Campaign'), 'sent' => __('Sent'), 'delivery_rate' => __('Delivered %'), 'read_rate' => __('Read %'), 'reply_rate' => __('Replied %'), 'failed' => __('Failed')]],
    'agents' => [__('Agents'), ['agent' => __('Agent'), 'replies' => __('Replies'), 'chats' => __('Chats'), 'avg_response_seconds' => __('Avg response (s)'), 'resolved' => __('Resolved')]],
    'flows' => [__('Chatbot flows'), ['flow' => __('Flow'), 'started' => __('Started'), 'completed' => __('Completed'), 'handoff' => __('Handed off'), 'completion_rate' => __('Completion %')]],
    'words' => [__('Top words in incoming messages'), ['word' => __('Word'), 'count' => __('Count')]],
] as $key => [$title, $cols])
<h2>{{ $title }}</h2>
@if (empty($a[$key]))<p class="muted">{{ __('No data in this period.') }}</p>@else
<table><thead><tr>@foreach ($cols as $c => $label)<th class="{{ $loop->first ? '' : 'r' }}">{{ $label }}</th>@endforeach</tr></thead><tbody>
@foreach ($a[$key] as $row)<tr>@foreach ($cols as $c => $label)<td class="{{ $loop->first ? '' : 'r' }}">{{ is_numeric($row[$c] ?? null) && ! $loop->first ? number_format((float) $row[$c], is_float($row[$c]) ? 1 : 0) : ($row[$c] ?? '—') }}</td>@endforeach</tr>@endforeach
</tbody></table>@endif
@endforeach
</body></html>
