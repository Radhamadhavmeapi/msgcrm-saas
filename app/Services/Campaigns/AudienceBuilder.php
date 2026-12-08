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
 *
 * Each recipient is given ONE of the campaign's numbers (sticky): the number they last chatted
 * with, otherwise the least loaded one, so the campaign spreads evenly. It never changes later.
 */
class AudienceBuilder
{
    /** @return array{total: int, skipped: int, invalid: int, never_chatted: int} */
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
        // Skipped: opted out, or confirmed not on WhatsApp. Everyone else is messaged.
        $push = function (?int $contactId, string $phone, ?string $skip) use (&$rows, $campaign, $pick) {
            $rows[$phone] ??= [
                'campaign_id' => $campaign->id,
                'workspace_id' => $campaign->workspace_id,
                'contact_id' => $contactId,
                'phone' => $phone,
                'variant' => $pick(),
                'wa_number_id' => null,
                'status' => $skip ? 'skipped' : 'pending',
                'error' => $skip,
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

        $query?->select(['contacts.id', 'contacts.phone', 'contacts.opted_out_at', 'contacts.on_whatsapp'])->orderBy('contacts.id')
            ->chunk(2000, function ($chunk) use ($push) {
                foreach ($chunk as $c) {
                    $push($c->id, $c->phone, self::skipReason($c));
                }
            });

        $pasted = array_filter(preg_split('/[\r\n,;\t]+/', implode("\n", (array) ($spec['phones'] ?? []))) ?: []);
        if ($pasted) {
            $known = [];
            foreach (array_chunk(array_unique(array_filter(array_map(fn ($p) => Phone::normalize($p), $pasted))), 1000) as $chunk) {
                Contact::whereIn('phone', $chunk)->get(['id', 'phone', 'opted_out_at', 'on_whatsapp'])->each(function ($c) use (&$known) {
                    $known[$c->phone] = $c;
                });
            }
            foreach ($pasted as $raw) {
                $phone = Phone::normalize($raw);
                if ($phone === null) {
                    $invalid++;

                    continue;
                }
                // New pasted numbers become contacts (subscribed; the launch consent tick covers them).
                $c = $known[$phone] ??= Contact::create(['phone' => $phone, 'source' => 'campaign paste', 'opted_in_at' => now(), 'opt_in_source' => 'campaign consent']);
                $push($c->id, $phone, self::skipReason($c));
            }
        }

        $neverChatted = $this->assignNumbers($campaign, $rows);

        foreach (array_chunk(array_values($rows), 1000) as $chunk) {
            DB::table('campaign_recipients')->insertOrIgnore($chunk);
        }

        $skipped = count(array_filter($rows, fn ($r) => $r['status'] === 'skipped'));
        $steps = $campaign->kind === 'drip' ? 1 + $campaign->steps()->count() : 1;
        $campaign->forceFill(['total' => (count($rows) - $skipped) * $steps + $skipped, 'skipped' => $skipped])->save();

        return ['total' => count($rows), 'skipped' => $skipped, 'invalid' => $invalid, 'never_chatted' => $neverChatted];
    }

    public static function skipReason(object $c): ?string
    {
        return match (true) {
            $c->opted_out_at !== null => 'opted_out',
            $c->on_whatsapp === false || $c->on_whatsapp === 0 => 'not_on_whatsapp',
            default => null,
        };
    }

    /**
     * Who an audience reaches, before launching: selected, opted out, not on WhatsApp, will receive (with short lists).
     *
     * @param  array<string, mixed>  $spec  from CampaignController::audienceSpec
     * @return array{selected: int, opted_out: int, not_on_whatsapp: int, will_receive: int, invalid: int, lists: array<string, list<array{phone: string, name: ?string}>>}
     */
    public static function breakdown(array $spec, int $listMax = 200): array
    {
        $out = ['selected' => 0, 'opted_out' => 0, 'not_on_whatsapp' => 0, 'will_receive' => 0, 'invalid' => 0, 'lists' => ['opted_out' => [], 'not_on_whatsapp' => [], 'will_receive' => []]];
        $add = function (string $phone, ?string $name, ?string $skip) use (&$out, $listMax) {
            $key = $skip ?? 'will_receive';
            $out['selected']++;
            $out[$key]++;
            if (count($out['lists'][$key]) < $listMax) {
                $out['lists'][$key][] = ['phone' => $phone, 'name' => $name];
            }
        };
        if (($spec['type'] ?? null) === 'paste') {
            $raw = array_filter(preg_split('/[\r\n,;\t]+/', (string) ($spec['phones'][0] ?? '')) ?: [], fn ($p) => trim($p) !== '');
            $phones = [];
            foreach ($raw as $p) {
                ($n = Phone::normalize($p)) ? $phones[$n] = true : $out['invalid']++;
            }
            $known = [];
            foreach (array_chunk(array_keys($phones), 1000) as $chunk) {
                Contact::whereIn('phone', $chunk)->get(['phone', 'name', 'opted_out_at', 'on_whatsapp'])->each(function ($c) use (&$known) {
                    $known[$c->phone] = $c;
                });
            }
            foreach (array_keys($phones) as $phone) {
                $c = $known[$phone] ?? null;
                $add((string) $phone, $c?->name, $c ? self::skipReason($c) : null);
            }

            return $out;
        }
        $q = match ($spec['type'] ?? 'all') {
            'segment' => isset($spec['segment_id']) ? Segment::find($spec['segment_id'])?->contactsQuery() : null,
            'tags' => ContactFilter::apply(Contact::query(), ['tags' => $spec['filters']['tags'] ?? []]),
            default => Contact::query(),
        };
        $q?->select(['contacts.id', 'contacts.phone', 'contacts.name', 'contacts.opted_out_at', 'contacts.on_whatsapp'])->orderBy('contacts.id')
            ->chunk(2000, function ($chunk) use ($add) {
                foreach ($chunk as $c) {
                    $add($c->phone, $c->name, self::skipReason($c));
                }
            });

        return $out;
    }

    /** "4 selected · 1 opted out · 1 not on WhatsApp · 2 will receive" */
    public static function summary(array $b): string
    {
        return __(':s selected · :o opted out · :w not on WhatsApp · :r will receive', ['s' => $b['selected'], 'o' => $b['opted_out'], 'w' => $b['not_on_whatsapp'], 'r' => $b['will_receive']]);
    }

    /**
     * Phone => the campaign number it last chatted with (in or out).
     *
     * @param  list<int>  $numberIds
     * @param  list<string|int>  $phones
     * @return array<string|int, int>
     */
    public static function lastNumbers(array $numberIds, array $phones): array
    {
        $last = [];
        foreach (array_chunk($phones, 1000) as $chunk) {
            $latest = DB::table('messages')->whereIn('wa_number_id', $numberIds)->whereIn('remote_phone', array_map('strval', $chunk))
                ->selectRaw('remote_phone, max(id) as id')->groupBy('remote_phone');
            DB::table('messages as m')->joinSub($latest, 'l', 'l.id', '=', 'm.id')->get(['m.remote_phone', 'm.wa_number_id'])
                ->each(function ($r) use (&$last) {
                    $last[$r->remote_phone] = (int) $r->wa_number_id;
                });
        }

        return $last;
    }

    /** Sticky assignment; returns how many recipients never chatted with any of the numbers. */
    private function assignNumbers(Campaign $campaign, array &$rows): int
    {
        $ids = array_values(array_unique(array_map('intval', $campaign->number_ids ?? [])));
        $phones = array_keys(array_filter($rows, fn ($r) => $r['status'] === 'pending'));
        if ($ids === [] || $phones === []) {
            return count($phones);
        }

        $last = self::lastNumbers($ids, $phones);
        $load = array_fill_keys($ids, 0);
        foreach ($phones as $p) {
            if (isset($last[$p], $load[$last[$p]])) {
                $rows[$p]['wa_number_id'] = $last[$p];
                $load[$last[$p]]++;
            }
        }
        foreach ($phones as $p) {
            if ($rows[$p]['wa_number_id'] === null) {
                $n = array_keys($load, min($load))[0];
                $rows[$p]['wa_number_id'] = $n;
                $load[$n]++;
            }
        }

        return count($phones) - count(array_intersect_key($last, array_flip($phones)));
    }
}
