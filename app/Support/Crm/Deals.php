<?php

namespace App\Support\Crm;

use App\Models\Deal;
use App\Models\DealItem;
use App\Models\PipelineStage;
use App\Support\Webhooks\Webhooks;
use Illuminate\Support\Facades\DB;

/** Deal lifecycle: stage moves (status, timestamps, timeline, automations), line items -> value. */
class Deals
{
    /** Move a deal to a stage (any pipeline stage of the deal's pipeline). Runs the stage's automations. */
    public static function move(Deal $deal, PipelineStage $stage, ?string $reason = null, ?int $userId = null, ?int $position = null): Deal
    {
        abort_unless($stage->pipeline_id === $deal->pipeline_id, 422, __('That stage belongs to another pipeline.'));
        $from = $deal->stage;
        if ($from?->id === $stage->id) {
            if ($position !== null) {
                $deal->forceFill(['position' => $position])->save();
            }

            return $deal;
        }

        $status = $stage->type;
        DB::transaction(function () use ($deal, $stage, $status, $reason, $position) {
            $deal->forceFill([
                'stage_id' => $stage->id,
                'status' => $status,
                'stage_entered_at' => now(),
                'closed_at' => $status === 'open' ? null : now(),
                'close_reason' => $status === 'open' ? null : ($reason ?? $deal->close_reason),
                'position' => $position ?? $deal->position,
            ])->save();
        });

        $deal->setRelation('stage', $stage);
        $type = match (true) {
            $status === 'won' => 'won',
            $status === 'lost' => 'lost',
            $from && $from->type !== 'open' => 'reopened',
            default => 'stage',
        };
        $deal->log($type, ['from' => $from?->name, 'to' => $stage->name, 'reason' => $reason], $userId);
        Webhooks::dispatch($deal->workspace_id, in_array($status, ['won', 'lost'], true) ? 'deal.'.$status : 'deal.stage_changed', ['deal' => $deal->toCard(), 'from_stage' => $from?->name]);
        StageAutomations::run($deal, $stage);
        $deal->contact && LeadScore::recalc($deal->contact);

        return $deal;
    }

    /**
     * Replace the line items; the deal value becomes the items' grand total (when there are items).
     *
     * @param  list<array<string, mixed>>  $items
     */
    public static function setItems(Deal $deal, array $items, ?int $userId = null): void
    {
        DB::transaction(function () use ($deal, $items) {
            $deal->items()->delete();
            foreach (array_values($items) as $i => $it) {
                $deal->items()->create([
                    'product_id' => $it['product_id'] ?? null, 'name' => $it['name'], 'quantity' => $it['quantity'], 'unit_price' => $it['unit_price'],
                    'discount_pct' => $it['discount_pct'] ?? 0, 'tax_rate' => $it['tax_rate'] ?? 0, 'sort' => $i,
                ]);
            }
        });
        $totals = self::totals($deal->load('items'));
        if ($deal->items->isNotEmpty() && (float) $deal->value !== $totals['total']) {
            $deal->forceFill(['value' => $totals['total']])->save();
        }
        $deal->log('items', ['count' => $deal->items->count(), 'total' => $totals['total']], $userId);
    }

    /** @return array{subtotal: float, discount: float, tax: float, total: float} */
    public static function totals(Deal $deal): array
    {
        $gross = $deal->items->sum(fn (DealItem $i) => $i->quantity * $i->unit_price);
        $net = $deal->items->sum(fn (DealItem $i) => $i->net());
        $tax = $deal->items->sum(fn (DealItem $i) => $i->tax());

        return ['subtotal' => round($gross, 2), 'discount' => round($gross - $net, 2), 'tax' => round($tax, 2), 'total' => round($net + $tax, 2)];
    }
}
