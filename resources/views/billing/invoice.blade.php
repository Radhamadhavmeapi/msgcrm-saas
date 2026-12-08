@php($m = fn ($v) => '₹'.number_format((float) $v, 2))
<!doctype html>
<html><head><meta charset="utf-8"><style>
body{font-family:'DejaVu Sans',sans-serif;font-size:11px;color:#1f2937;margin:0}
h1{font-size:18px;margin:0 0 4px}
.muted{color:#6b7280}
table{width:100%;border-collapse:collapse}
.box td{vertical-align:top;padding:0 12px 0 0;width:50%}
.lines th{background:#f3f4f6;text-align:left;padding:6px;border-bottom:1px solid #e5e7eb;font-size:10px;text-transform:uppercase}
.lines td{padding:6px;border-bottom:1px solid #f3f4f6}
.r{text-align:right}
.tot td{padding:3px 6px}
.grand td{font-weight:bold;font-size:13px;border-top:2px solid #111827;padding-top:6px}
</style></head><body>
<table class="box"><tr>
<td>@if(!empty($logo))<img src="{{ $logo }}" style="height:34px;width:auto;margin-bottom:8px"><br>@endif<h1>{{ $i->type === 'credit_note' ? __('Credit note') : __('Tax invoice') }}</h1><div class="muted">{{ $i->number }} · {{ $i->issued_at->format('d M Y') }}@if($i->type === 'credit_note' && $i->credits_invoice_id) · {{ __('Cancels invoice :n', ['n' => \App\Models\Invoice::withoutGlobalScopes()->find($i->credits_invoice_id)?->number]) }}@endif</div></td>
<td class="r"><strong>{{ $i->seller['name'] ?? '' }}</strong><br>{!! nl2br(e($i->seller['address'] ?? '')) !!}
@if(!empty($i->seller['gstin']))<br>GSTIN: {{ $i->seller['gstin'] }}@endif
@if(!empty($i->seller['state_code']))<br>{{ __('State code') }}: {{ $i->seller['state_code'] }}@endif
@if(!empty($i->seller['email']))<br>{{ $i->seller['email'] }}@endif</td>
</tr></table>
<br>
<table class="box"><tr><td>
<div class="muted">{{ __('Billed to') }}</div>
<strong>{{ $i->buyer['name'] ?? '' }}</strong><br>{!! nl2br(e($i->buyer['address'] ?? '')) !!}
@if(!empty($i->buyer['gstin']))<br>GSTIN: {{ $i->buyer['gstin'] }}@endif
@if(!empty($i->buyer['state_code']))<br>{{ __('Place of supply (state code)') }}: {{ $i->buyer['state_code'] }}@endif
@if(!empty($i->buyer['email']))<br>{{ $i->buyer['email'] }}@endif
</td><td class="r"><div class="muted">{{ __('Payment') }}</div>#{{ $i->payment_id }} · {{ strtoupper($i->payment?->method ?? '') }}@if($i->payment?->reference)<br>{{ __('Ref') }}: {{ $i->payment->reference }}@endif
<br>SAC 998431</td></tr></table>
<br>
<table class="lines"><thead><tr><th>{{ __('Description') }}</th><th class="r">{{ __('Amount') }}</th></tr></thead><tbody>
@foreach($i->lines as $l)<tr><td>{{ $l['label'] }}</td><td class="r">{{ $m($l['amount']) }}</td></tr>@endforeach
</tbody></table>
<br>
<table class="tot" style="width:45%;margin-left:55%">
<tr><td>{{ __('Taxable value') }}</td><td class="r">{{ $m($i->subtotal - $i->discount) }}</td></tr>
@if($i->cgst > 0)<tr><td>CGST</td><td class="r">{{ $m($i->cgst) }}</td></tr><tr><td>SGST</td><td class="r">{{ $m($i->sgst) }}</td></tr>@endif
@if($i->igst > 0)<tr><td>IGST</td><td class="r">{{ $m($i->igst) }}</td></tr>@endif
<tr class="grand"><td>{{ __('Total') }}</td><td class="r">{{ $m($i->total) }}</td></tr>
</table>
<p class="muted" style="margin-top:40px">{{ __('This is a computer-generated invoice and needs no signature.') }}</p>
</body></html>
