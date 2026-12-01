<?php

namespace App\Services\Campaigns;

use App\Models\Campaign;
use App\Models\Contact;
use App\Models\Segment;
use App\Support\Contacts\ContactFilter;
use App\Support\Phone;
use Illuminate\Support\Facades\DB;

/**
 * Turns an audience spec into campaign_recipients rows (deduped by phone). Opted-out contacts are
 * recorded as "skipped" so reports show why they were not messaged.
 *
 * Spec: segment_id | filters (ContactFilter) | contact_ids | phones (raw pasted numbers).
 */
class AudienceBuilder
{
    /** @return array{total: int, skipped: int, invalid: int} */
    public function build(Campaign $campaign, array $spec): array
    {
        $variants = collect($campaign->variants ?? [])->filter(fn ($v) => ($v['weight'] ?? 0) > 0)->values();
        $pick = function () use ($variants): ?string {
            if ($variants->count() < 2) {
                return $variants->first()['key'] ?? null;
            }
            $roll = random_int(1, (int) $variants->sum('weight'));
            foreach ($variants as $v) {
                if (($roll -= (int) $v['weight']) <= 0) {
                    return $v['key'];
                }
            }

            return $variants->last()['key'];
        };

        $rows = [];
        $invalid = 0;
        $push = function (?int $contactId, string $phone, bool $optedOut) use (&$rows, $campaign, $pick) {
            $rows[$phone] ??= [
                'campaign_id' => $campaign->id,
                'workspace_id' => $campaign->workspace_id,
                'contact_id' => $contactId,
                'phone' => $phone,
                'variant' => $pick(),
                'status' => $optedOut ? 'skipped' : 'pending',
                'error' => $optedOut ? 'opted_out' : null,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        };

        $query = null;
        if (! empty($spec['segment_id'])) {
            $query = Segment::findOrFail((int) $spec['segment_id'])->contactsQuery();
        } elseif (! empty($spec['filters']) || ! empty($spec['all'])) {
            $query = ContactFilter::apply(Contact::query(), ContactFilter::clean((array) ($spec['filters'] ?? [])));
        }
        if (! empty($spec['contact_ids'])) {
            $query = ($query ?? Contact::query())->whereIn('contacts.id', array_map('intval', (array) $spec['contact_ids']));
        }

        $query?->select(['contacts.id', 'contacts.phone', 'contacts.opted_out_at'])->orderBy('contacts.id')
            ->chunk(2000, function ($chunk) use ($push) {
                foreach ($chunk as $c) {
                    $push($c->id, $c->phone, $c->opted_out_at !== null);
                }
            });

        $pasted = array_filter(preg_split('/[\r\n,;\t]+/', implode("\n", (array) ($spec['phones'] ?? []))) ?: []);
        if ($pasted) {
            $known = [];
            foreach (array_chunk(array_unique(array_filter(array_map(fn ($p) => Phone::normalize($p), $pasted))), 1000) as $chunk) {
                Contact::whereIn('phone', $chunk)->get(['id', 'phone', 'opted_out_at'])->each(function ($c) use (&$known) {
                    $known[$c->phone] = $c;
                });
            }
            foreach ($pasted as $raw) {
                $phone = Phone::normalize($raw);
                if ($phone === null) {
                    $invalid++;

                    continue;
                }
                $c = $known[$phone] ?? null;
                $push($c?->id, $phone, $c?->opted_out_at !== null);
            }
        }

        foreach (array_chunk(array_values($rows), 1000) as $chunk) {
            DB::table('campaign_recipients')->insertOrIgnore($chunk);
        }

        $skipped = count(array_filter($rows, fn ($r) => $r['status'] === 'skipped'));
        $steps = $campaign->kind === 'drip' ? 1 + $campaign->steps()->count() : 1;
        $campaign->forceFill(['total' => (count($rows) - $skipped) * $steps + $skipped, 'skipped' => $skipped])->save();

        return ['total' => count($rows), 'skipped' => $skipped, 'invalid' => $invalid];
    }
}
