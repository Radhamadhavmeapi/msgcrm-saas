<?php

namespace App\Support\Exports;

use App\Models\Campaign;
use App\Models\CampaignRecipient;

/** Campaign recipients with delivery status, plus a summary sheet (XLSX). Params: campaign_id. */
class CampaignExport extends Exporter
{
    private function campaign(): Campaign
    {
        return Campaign::findOrFail((int) ($this->params['campaign_id'] ?? 0));
    }

    public function title(): string
    {
        return 'Recipients';
    }

    public function filename(): string
    {
        return 'campaign-'.$this->campaign()->id.'-'.$this->campaign()->name.'-report';
    }

    public function estimate(): int
    {
        return CampaignRecipient::where('campaign_id', $this->campaign()->id)->count();
    }

    public function columns(): array
    {
        return ['phone', 'name', 'variant', 'status', 'error', 'number', 'sent_at', 'delivered_at', 'read_at', 'replied_at'];
    }

    public function rows(): iterable
    {
        foreach (CampaignRecipient::where('campaign_id', $this->campaign()->id)->with(['contact:id,name', 'number:id,name,phone'])->lazyById(1000) as $r) {
            yield ['+'.$r->phone, $r->contact?->name, $r->variant, $r->status, $r->error, $r->number?->name ?: $r->number?->phone,
                $r->sent_at?->toDateTimeString(), $r->delivered_at?->toDateTimeString(), $r->read_at?->toDateTimeString(), $r->replied_at?->toDateTimeString()];
        }
    }

    public function extraSheets(): array
    {
        $c = $this->campaign();
        $by = CampaignRecipient::where('campaign_id', $c->id)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $total = (int) $by->sum();
        $count = fn (string $col) => CampaignRecipient::where('campaign_id', $c->id)->whereNotNull($col)->count();
        $pct = fn (int $n) => $total ? round($n / $total * 100, 1).'%' : '—';
        [$sent, $delivered, $read, $replied] = [$count('sent_at'), $count('delivered_at'), $count('read_at'), $count('replied_at')];

        return ['Summary' => ['columns' => ['metric', 'value', 'share'], 'rows' => [
            ['Campaign', $c->name, ''], ['Status', $c->status, ''], ['Recipients', $total, ''],
            ['Sent', $sent, $pct($sent)], ['Delivered', $delivered, $pct($delivered)], ['Read', $read, $pct($read)], ['Replied', $replied, $pct($replied)],
            ['Failed', (int) ($by['failed'] ?? 0), $pct((int) ($by['failed'] ?? 0))], ['Skipped', (int) ($by['skipped'] ?? 0), $pct((int) ($by['skipped'] ?? 0))],
        ]]];
    }
}
