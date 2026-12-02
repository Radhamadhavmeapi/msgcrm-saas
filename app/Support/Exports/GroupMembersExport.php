<?php

namespace App\Support\Exports;

use App\Models\Contact;
use App\Models\WaGroup;
use App\Models\WaNumber;
use App\Services\WhatsAppEngine;
use Illuminate\Support\Collection;

/**
 * Group members, live from WhatsApp. Params: group_id (one group) or all=true (every group of the
 * workspace's connected numbers, one row per person with a "groups" column).
 */
class GroupMembersExport extends Exporter
{
    private function all(): bool
    {
        return ! empty($this->params['all']);
    }

    /** @return Collection<int, WaGroup> */
    private function groups(): Collection
    {
        $q = WaGroup::query()->with('number')->whereIn('wa_number_id', WaNumber::where('status', 'connected')->select('id'));

        return $this->all() ? $q->orderBy('subject')->get() : $q->whereKey((int) ($this->params['group_id'] ?? 0))->get();
    }

    public function title(): string
    {
        return 'Members';
    }

    public function filename(): string
    {
        return $this->all() ? 'all-group-members-'.now()->format('Y-m-d') : 'group-'.($this->groups()->first()?->subject ?? 'members').'-members';
    }

    public function estimate(): int
    {
        return (int) $this->groups()->sum('size');
    }

    public function alwaysQueued(): bool
    {
        return $this->all();
    }

    public function columns(): array
    {
        return $this->all() ? ['phone', 'name', 'groups', 'group_count', 'admin_in'] : ['phone', 'name', 'admin', 'group'];
    }

    public function rows(): iterable
    {
        $engine = app(WhatsAppEngine::class);
        $people = [];
        foreach ($this->groups() as $i => $g) {
            if ($i > 0) {
                usleep(250_000); // gentle on WhatsApp
            }
            $members = rescue(fn () => $engine->group($g->number, $g->jid)['participants'] ?? [], [], false);
            $names = Contact::whereIn('phone', collect($members)->pluck('phone')->filter())->pluck('name', 'phone');
            $own = $g->number?->phone;
            foreach ($members as $m) {
                $phone = $m['phone'] ?? null;
                if ($phone && $phone === $own) {
                    continue; // our own number
                }
                if (! $this->all()) {
                    yield [$phone ? '+'.$phone : '(hidden)', $phone ? ($names[$phone] ?? '') : '', $m['admin'] ?? '', $g->subject];

                    continue;
                }
                $key = $phone ?? ($m['jid'] ?? uniqid('hidden', true));
                $people[$key] ??= ['phone' => $phone, 'name' => $phone ? ($names[$phone] ?? '') : '', 'groups' => [], 'admin' => []];
                $people[$key]['groups'][] = $g->subject;
                if (! empty($m['admin'])) {
                    $people[$key]['admin'][] = $g->subject;
                }
            }
        }
        foreach ($people as $p) {
            yield [$p['phone'] ? '+'.$p['phone'] : '(hidden)', $p['name'], implode('; ', array_unique($p['groups'])), count(array_unique($p['groups'])), implode('; ', array_unique($p['admin']))];
        }
    }
}
