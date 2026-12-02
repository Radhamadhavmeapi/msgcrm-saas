@php($cur = $currency === 'INR' ? '₹' : $currency.' ')
@php($m = fn ($v) => $cur.number_format((float) $v, 2))
<!doctype html>
<html><head><meta charset="utf-8"><style>
body{font-family:'DejaVu Sans',sans-serif;font-size:11px;color:#1f2937;margin:0}
h1{font-size:20px;margin:0 0 4px;color:#0f9f6e}
.muted{color:#6b7280}
table{width:100%;border-collapse:collapse}
.box td{vertical-align:top;padding:0 12px 0 0;width:50%}
.lines th{background:#f3f4f6;text-align:left;padding:6px;border-bottom:1px solid #e5e7eb;font-size:9px;text-transform:uppercase}
.lines td{padding:6px;border-bottom:1px solid #f3f4f6}
.r{text-align:right}
.tot td{padding:3px 6px}
.grand td{font-weight:bold;font-size:13px;border-top:2px solid #111827;padding-top:6px}
.logo{max-height:56px;max-width:180px;margin-bottom:6px}
.terms{margin-top:24px;font-size:9.5px;color:#4b5563;border-top:1px solid #e5e7eb;padding-top:8px}
</style></head><body>
<table class="box"><tr>
<td>@if($logo)<img class="logo" src="{{ $logo }}"><br>@endif<h1>{{ __('Quotation') }}</h1>
<div class="muted">{{ $number }} · {{ $date->format('d M Y') }}<br>{{ __('Valid until') }}: {{ $date->copy()->addDays($validity)->format('d M Y') }}</div></td>
<td class="r"><strong>{{ $seller['name'] ?? '' }}</strong><br>{!! nl2br(e($seller['address'] ?? '')) !!}
@if(!empty($seller['gstin']))<br>GSTIN: {{ $seller['gstin'] }}@endif
@if(!empty($seller['email']))<br>{{ $seller['email'] }}@endif
@if(!empty($seller['phone']))<br>{{ $seller['phone'] }}@endif</td>
</tr></table>
<br>
<table class="box"><tr><td>
<div class="muted">{{ __('Prepared for') }}</div>
<strong>{{ $deal->contact?->name ?: ($deal->company?->name ?? '') }}</strong>
@if($deal->company && $deal->contact)<br>{{ $deal->company->name }}@endif
@if($deal->company?->gstin)<br>GSTIN: {{ $deal->company->gstin }}@endif
@if($deal->contact)<br>+{{ $deal->contact->phone }}@endif
@if($deal->contact?->email)<br>{{ $deal->contact->email }}@endif
</td><td class="r"><div class="muted">{{ __('Regarding') }}</div>{{ $deal->title }}@if($deal->owner)<br>{{ __('Contact person') }}: {{ $deal->owner->name }}@endif</td></tr></table>
<br>
<table class="lines"><thead><tr><th>#</th><th>{{ __('Item') }}</th><th class="r">{{ __('Qty') }}</th><th class="r">{{ __('Rate') }}</th><th class="r">{{ __('Disc.') }}</th><th class="r">{{ __('GST') }}</th><th class="r">{{ __('Amount') }}</th></tr></thead><tbody>
@forelse($deal->items as $n => $it)
<tr><td>{{ $n + 1 }}</td><td>{{ $it->name }}@if($it->product?->sku)<br><span class="muted">{{ $it->product->sku }}</span>@endif</td><td class="r">{{ rtrim(rtrim(number_format($it->quantity, 2), '0'), '.') }}</td><td class="r">{{ $m($it->unit_price) }}</td><td class="r">{{ $it->discount_pct > 0 ? rtrim(rtrim(number_format($it->discount_pct, 2), '0'), '.').'%' : '—' }}</td><td class="r">{{ $it->tax_rate > 0 ? rtrim(rtrim(number_format($it->tax_rate, 2), '0'), '.').'%' : '—' }}</td><td class="r">{{ $m($it->total()) }}</td></tr>
@empty
<tr><td>1</td><td>{{ $deal->title }}</td><td class="r">1</td><td class="r">{{ $m($deal->value) }}</td><td class="r">—</td><td class="r">—</td><td class="r">{{ $m($deal->value) }}</td></tr>
@endforelse
</tbody></table>
<br>
<table class="tot" style="width:45%;margin-left:55%">
@if($deal->items->isNotEmpty())
<tr><td>{{ __('Subtotal') }}</td><td class="r">{{ $m($totals['subtotal']) }}</td></tr>
@if($totals['discount'] > 0)<tr><td>{{ __('Discount') }}</td><td class="r">−{{ $m($totals['discount']) }}</td></tr>@endif
@if($totals['tax'] > 0)<tr><td>{{ __('GST') }}</td><td class="r">{{ $m($totals['tax']) }}</td></tr>@endif
<tr class="grand"><td>{{ __('Total') }}</td><td class="r">{{ $m($totals['total']) }}</td></tr>
@else
<tr class="grand"><td>{{ __('Total') }}</td><td class="r">{{ $m($deal->value) }}</td></tr>
@endif
</table>
@if($terms)<div class="terms"><strong>{{ __('Terms') }}</strong><br>{!! nl2br(e($terms)) !!}</div>@endif
@if(!empty($poweredBy))<div style="margin-top:28px;text-align:center;color:#9ca3af;font-size:8.5px">{{ __('Created with') }} <img src="{{ $poweredBy }}" style="height:11px;width:auto;vertical-align:middle"></div>@endif
</body></html>
