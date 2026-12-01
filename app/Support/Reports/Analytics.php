<?php

namespace App\Support\Reports;

use App\Models\Campaign;
use App\Models\Contact;
use App\Models\Flow;
use App\Models\FlowSession;
use App\Models\KeywordRule;
use App\Models\Message;
use App\Models\User;
use App\Models\WaNumber;
use App\Support\Tenancy\CurrentWorkspace;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** Workspace analytics for a date range (current workspace scope applies to every model). */
class Analytics
{
    public function __construct(public CarbonInterface $from, public CarbonInterface $to, public string $tz = 'UTC') {}

    /** SQL for the local calendar day of a UTC timestamp column (fixed offset of the workspace zone). */
    private function day(string $col): string
    {
        $min = (int) round($this->from->copy()->setTimezone($this->tz)->utcOffset());

        return DB::connection()->getDriverName() === 'sqlite'
            ? "DATE({$col}, '{$min} minutes')"
            : "DATE(DATE_ADD({$col}, INTERVAL {$min} MINUTE))";
    }

    /** @return list<string> local dates in the range */
    private function days(): array
    {
        $out = [];
        $end = $this->to->copy()->setTimezone($this->tz)->toDateString();
        for ($d = $this->from->copy()->setTimezone($this->tz)->startOfDay(); $d->toDateString() <= $end; $d = $d->addDay()) {
            $out[] = $d->toDateString();
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return [
            'summary' => $this->summary(),
            'daily' => $this->daily(),
            'byNumber' => $this->byNumber(),
            'bySource' => $this->bySource(),
            'campaigns' => $this->campaigns(),
            'agents' => $this->agents(),
            'flows' => $this->flows(),
            'keywords' => $this->keywords(),
            'words' => $this->topWords(),
            'growth' => $this->growth(),
        ];
    }

    private function range($q, string $col = 'created_at')
    {
        return $q->whereBetween($col, [$this->from, $this->to]);
    }

    public function summary(): array
    {
        $out = $this->range(Message::where('direction', 'out')->where('source', '!=', 'warmup'));
        $sent = (clone $out)->count();
        $delivered = (clone $out)->whereIn('status', ['delivered', 'read'])->count();
        $read = (clone $out)->where('status', 'read')->count();
        $failed = (clone $out)->where('status', 'failed')->count();
        $received = $this->range(Message::where('direction', 'in'))->count();
        $messaged = (clone $out)->distinct()->count('remote_phone');
        $replied = $messaged ? $this->range(Message::where('direction', 'in'))->whereIn('remote_phone', (clone $out)->select('remote_phone'))->distinct()->count('remote_phone') : 0;
        $pct = fn ($a, $b) => $b ? round($a / $b * 100, 1) : null;

        return [
            'sent' => $sent, 'received' => $received, 'delivered' => $delivered, 'read' => $read, 'failed' => $failed,
            'delivery_rate' => $pct($delivered, $sent), 'read_rate' => $pct($read, $sent), 'reply_rate' => $pct($replied, $messaged),
            'new_contacts' => $this->range(Contact::query())->count(),
            'avg_response_seconds' => (int) $this->range(Message::where('direction', 'out')->whereNotNull('response_seconds'))->avg('response_seconds'),
        ];
    }

    /** @return list<array{date: string, sent: int, received: int}> */
    public function daily(): array
    {
        $rows = $this->range(Message::query()->where('source', '!=', 'warmup'))
            ->selectRaw($this->day('created_at')." d, SUM(direction = 'out') sent, SUM(direction = 'in') received")->groupBy('d')->get()->keyBy('d');

        return array_map(fn ($k) => ['date' => $k, 'sent' => (int) ($rows[$k]->sent ?? 0), 'received' => (int) ($rows[$k]->received ?? 0)], $this->days());
    }

    public function byNumber(): array
    {
        $names = WaNumber::withTrashed()->get(['id', 'name', 'phone'])->keyBy('id');

        return $this->range(Message::query())->selectRaw("wa_number_id, SUM(direction = 'out') sent, SUM(direction = 'in') received, SUM(status = 'failed') failed")
            ->groupBy('wa_number_id')->orderByDesc('sent')->get()
            ->map(fn ($r) => ['number' => $names[$r->wa_number_id]->name ?? $names[$r->wa_number_id]->phone ?? '#'.$r->wa_number_id, 'sent' => (int) $r->sent, 'received' => (int) $r->received, 'failed' => (int) $r->failed])->all();
    }

    public function bySource(): array
    {
        return $this->range(Message::where('direction', 'out'))->selectRaw("COALESCE(source, 'manual') source, COUNT(*) c")->groupBy('source')->orderByDesc('c')->get()
            ->map(fn ($r) => ['source' => $r->source, 'count' => (int) $r->c])->all();
    }

    public function campaigns(): array
    {
        return $this->range(Campaign::query())->orderByDesc('id')->limit(50)->get(['id', 'name', 'kind', 'status', 'total', 'sent', 'delivered', 'read', 'replied', 'failed', 'created_at'])
            ->map(fn (Campaign $c) => [
                ...$c->only(['id', 'name', 'kind', 'status', 'total', 'sent', 'delivered', 'read', 'replied', 'failed']),
                'delivery_rate' => $c->sent ? round($c->delivered / $c->sent * 100, 1) : null,
                'read_rate' => $c->sent ? round($c->read / $c->sent * 100, 1) : null,
                'reply_rate' => $c->sent ? round($c->replied / $c->sent * 100, 1) : null,
            ])->all();
    }

    public function agents(): array
    {
        $rows = $this->range(Message::where('direction', 'out')->whereNotNull('sent_by'))
            ->selectRaw('sent_by, COUNT(*) replies, AVG(response_seconds) avg_response, COUNT(DISTINCT remote_phone) chats')->groupBy('sent_by')->get();
        $resolved = $this->range(DB::table('conversations')->where('workspace_id', app(CurrentWorkspace::class)->id())->whereNotNull('resolved_by'), 'resolved_at')
            ->selectRaw('resolved_by, COUNT(*) c')->groupBy('resolved_by')->pluck('c', 'resolved_by');
        $users = User::whereIn('id', $rows->pluck('sent_by')->merge($resolved->keys()))->pluck('name', 'id');

        return $users->map(fn ($name, $id) => [
            'agent' => $name,
            'replies' => (int) ($rows->firstWhere('sent_by', $id)->replies ?? 0),
            'chats' => (int) ($rows->firstWhere('sent_by', $id)->chats ?? 0),
            'avg_response_seconds' => (int) ($rows->firstWhere('sent_by', $id)->avg_response ?? 0),
            'resolved' => (int) ($resolved[$id] ?? 0),
        ])->sortByDesc('replies')->values()->all();
    }

    public function flows(): array
    {
        $names = Flow::withTrashed()->pluck('name', 'id');

        return $this->range(FlowSession::query())->selectRaw("flow_id, COUNT(*) started, SUM(status = 'completed') completed, SUM(status = 'handoff') handoff, SUM(status IN ('timeout', 'expired')) expired")
            ->groupBy('flow_id')->orderByDesc('started')->get()
            ->map(fn ($r) => ['flow' => $names[$r->flow_id] ?? '#'.$r->flow_id, 'started' => (int) $r->started, 'completed' => (int) $r->completed, 'handoff' => (int) $r->handoff, 'expired' => (int) $r->expired, 'completion_rate' => $r->started ? round($r->completed / $r->started * 100, 1) : null])->all();
    }

    /** Keyword rules by hits (all-time counter) plus last hit. */
    public function keywords(): array
    {
        return KeywordRule::where('hits', '>', 0)->orderByDesc('hits')->limit(10)->get(['name', 'keywords', 'hits', 'last_hit_at'])
            ->map(fn ($k) => ['rule' => $k->name, 'keywords' => implode(', ', array_slice((array) $k->keywords, 0, 4)), 'hits' => (int) $k->hits, 'last_hit_at' => $k->last_hit_at?->toIso8601String()])->all();
    }

    /** Most common words in incoming messages (stop words removed). */
    public function topWords(): array
    {
        $stop = array_flip(explode(' ', 'the a an and or to of in is it i you me my we our for on at be this that with are was have has do can will hi hello ok okay yes no please thanks thank sir madam ji hai hain ka ki ke ko se me mein aur kya bhi to na nahi haan h ho'));
        $counts = [];
        $this->range(Message::where('direction', 'in')->where('type', 'text'))->latest('id')->limit(5000)->pluck('body')->each(function ($b) use (&$counts, $stop) {
            foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower((string) $b)) ?: [] as $w) {
                if (mb_strlen($w) >= 3 && ! isset($stop[$w]) && ! ctype_digit($w)) {
                    $counts[$w] = ($counts[$w] ?? 0) + 1;
                }
            }
        });
        arsort($counts);

        return collect(array_slice($counts, 0, 15, true))->map(fn ($c, $w) => ['word' => (string) $w, 'count' => $c])->values()->all();
    }

    public function growth(): array
    {
        $base = Contact::where('created_at', '<', $this->from)->count();
        $rows = $this->range(Contact::withTrashed())->selectRaw($this->day('created_at').' d, COUNT(*) c')->groupBy('d')->pluck('c', 'd');
        $opt = $this->range(Contact::whereNotNull('opted_out_at'), 'opted_out_at')->selectRaw($this->day('opted_out_at').' d, COUNT(*) c')->groupBy('d')->pluck('c', 'd');
        $out = [];
        $total = $base;
        foreach ($this->days() as $k) {
            $total += (int) ($rows[$k] ?? 0);
            $out[] = ['date' => $k, 'new' => (int) ($rows[$k] ?? 0), 'opted_out' => (int) ($opt[$k] ?? 0), 'total' => $total];
        }

        return $out;
    }
}
