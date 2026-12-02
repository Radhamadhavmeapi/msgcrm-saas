<?php

namespace App\Console\Commands;

use App\Models\Campaign;
use App\Models\Contact;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\Plan;
use App\Models\User;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Services\Campaigns\AudienceBuilder;
use App\Services\Campaigns\CampaignLifecycle;
use App\Services\WhatsAppEngine;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Load test of the sending pipeline against the engine in dry-run mode (development only).
 *
 *   php artisan msgsaas:load-test setup --numbers=3
 *   php artisan msgsaas:load-test run --messages=10000 --min=0 --max=0 --scenario
 *   php artisan msgsaas:load-test gaps <campaign-id>
 *   php artisan msgsaas:load-test cleanup
 *
 * Refuses to run in production and unless the engine reports dry_run=true, so it can never send
 * a real WhatsApp message. Contacts use the fake range +91 99800 xxxxx.
 */
class LoadTest extends Command
{
    protected $signature = 'msgsaas:load-test {action : setup|run|watch|gaps|cleanup} {campaign? : campaign id for watch/gaps}
        {--numbers=3} {--messages=10000} {--min=0 : min gap seconds} {--max=0 : max gap seconds}
        {--scenario : drop a number, reconnect it, pause/resume the campaign and cap a number during the run}
        {--hourly-cap=0 : hourly cap for the last number (scenario)} {--report= : write the JSON summary here}';

    protected $description = 'Dry-run load test of campaigns (dev only; engine must be in ENGINE_DRY_RUN mode)';

    private const EMAIL = 'loadtest@dev.msgsaas.test';

    public function handle(WhatsAppEngine $engine, CurrentWorkspace $current): int
    {
        if (app()->environment('production')) {
            $this->error('Refusing to run in production.');

            return self::FAILURE;
        }
        $health = rescue(fn () => $engine->health(), [], false);
        if (empty($health['dry_run'])) {
            $this->error('The engine at '.config('services.engine.url', 'ENGINE_URL').' is not in dry-run mode (ENGINE_DRY_RUN=1). Refusing.');

            return self::FAILURE;
        }

        return match ($this->argument('action')) {
            'setup' => $this->setup($engine, $current),
            'run' => $this->runTest($engine, $current),
            'gaps' => $this->gaps((int) $this->argument('campaign'), $current),
            'watch' => $this->watch((int) $this->argument('campaign'), $current),
            'cleanup' => $this->cleanup(),
            default => self::INVALID,
        };
    }

    private function workspace(): ?Workspace
    {
        return User::where('email', self::EMAIL)->first()?->workspaces()->first();
    }

    private function setup(WhatsAppEngine $engine, CurrentWorkspace $current): int
    {
        $user = User::firstOrCreate(['email' => self::EMAIL], ['name' => 'Load Test', 'password' => Hash::make(Str::random(32)), 'email_verified_at' => now()]);
        $ws = $user->workspaces()->first();
        if (! $ws) {
            $ws = Workspace::forceCreate(['name' => 'Load test', 'owner_id' => $user->id, 'timezone' => 'Asia/Kolkata', 'status' => 'active']);
            $ws->users()->attach($user->id, ['role' => 'owner']);
        }
        $plan = Plan::where('name', 'Load test (unlimited)')->first() ?? Plan::forceCreate(['name' => 'Load test (unlimited)', 'price' => 0, 'currency' => 'INR', 'interval' => 'month', 'max_numbers' => 20, 'is_public' => false, 'is_active' => false, 'features' => []]);
        $ws->forceFill(['plan_id' => $plan->id, 'plan_expires_at' => now()->addDays(2)])->save();

        $current->runAs($ws, function () use ($engine) {
            $have = WaNumber::count();
            for ($i = $have; $i < (int) $this->option('numbers'); $i++) {
                $n = WaNumber::create(['name' => 'Dry '.($i + 1), 'connect_method' => 'qr', 'status' => 'pending']);
                $engine->connect($n, 'qr');
            }
            foreach (WaNumber::where('status', '!=', 'connected')->get() as $n) {
                $engine->connect($n, 'qr');
            }
        });
        sleep(3);
        $nums = $current->runAs($ws, fn () => WaNumber::get(['id', 'name', 'phone', 'status']));
        $this->table(['id', 'name', 'phone', 'status'], $nums->toArray());

        return self::SUCCESS;
    }

    private function runTest(WhatsAppEngine $engine, CurrentWorkspace $current): int
    {
        $ws = $this->workspace() ?? throw new \RuntimeException('Run setup first.');
        $count = (int) $this->option('messages');

        return $current->runAs($ws, function () use ($ws, $count, $engine) {
            $numbers = WaNumber::where('status', 'connected')->orderBy('id')->get();
            if ($numbers->isEmpty()) {
                $this->error('No connected dry-run numbers; run setup.');

                return self::FAILURE;
            }
            $numbers->each->forceFill(['hourly_cap' => null, 'daily_cap' => null, 'sending_paused_at' => null])->each->save();

            // Contacts in the fake range, created in bulk.
            $tag = 'lt'.now()->format('His');
            $have = Contact::where('phone', 'like', '9199800%')->count();
            if ($have < $count) {
                $rows = [];
                for ($i = $have; $i < $count; $i++) {
                    $rows[] = ['workspace_id' => $ws->id, 'phone' => '9199800'.str_pad((string) $i, 5, '0', STR_PAD_LEFT), 'name' => 'Load '.$i, 'created_at' => now(), 'updated_at' => now()];
                    if (count($rows) === 1000) {
                        DB::table('contacts')->insertOrIgnore($rows);
                        $rows = [];
                    }
                }
                $rows && DB::table('contacts')->insertOrIgnore($rows);
            }
            $tpl = MessageTemplate::firstOrCreate(['name' => 'Load test'], ['type' => 'text', 'body' => 'Hi {{first_name|there}}, load test {{phone}} {Hello|Hi|Hey} 👋']);

            $c = Campaign::create([
                'name' => "Load test {$count} @ {$this->option('min')}-{$this->option('max')}s", 'kind' => 'bulk', 'status' => 'draft', 'template_id' => $tpl->id,
                'number_ids' => $numbers->pluck('id')->all(),
                'settings' => ['min_delay' => (int) $this->option('min'), 'max_delay' => (int) $this->option('max'), 'batch_size' => 0, 'timezone' => 'Asia/Kolkata'],
                'audience' => ['all' => true], 'created_by' => $ws->owner_id,
            ]);
            $t0 = microtime(true);
            $built = app(AudienceBuilder::class)->build($c, ['all' => true]);
            // Only the fake range, capped at --messages.
            DB::table('campaign_recipients')->where('campaign_id', $c->id)->where('phone', 'not like', '9199800%')->delete();
            $extra = DB::table('campaign_recipients')->where('campaign_id', $c->id)->orderBy('id')->skip($count)->take(PHP_INT_MAX)->pluck('id');
            $extra->chunk(1000)->each(fn ($ids) => DB::table('campaign_recipients')->whereIn('id', $ids)->delete());
            $c->forceFill(['total' => DB::table('campaign_recipients')->where('campaign_id', $c->id)->count()])->save();
            $this->info(sprintf('Campaign %d: %d recipients, audience built in %.1fs', $c->id, $c->total, microtime(true) - $t0));

            $lifecycle = app(CampaignLifecycle::class);
            $lifecycle->start($c);
            $start = microtime(true);
            $events = [];
            $done = [];
            $samples = [];
            $last = 0;
            $cap = (int) $this->option('hourly-cap');

            while (true) {
                sleep(10);
                $el = (int) (microtime(true) - $start);
                $c->refresh();
                $sent = Message::where('campaign_id', $c->id)->where('direction', 'out')->count();
                $per = Message::where('campaign_id', $c->id)->where('direction', 'out')->selectRaw('wa_number_id, count(*) c')->groupBy('wa_number_id')->pluck('c', 'wa_number_id');
                $st = DB::table('campaign_recipients')->where('campaign_id', $c->id)->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');
                $samples[] = ['t' => $el, 'sent' => $sent, 'per_number' => $per, 'status' => $st, 'campaign' => $c->status, 'reason' => $c->status_reason];
                $this->line(sprintf('%5ds  sent %6d  (+%4d/10s)  failed %4d  pending %6d  %s%s  per number %s',
                    $el, $sent, $sent - $last, $st['failed'] ?? 0, ($st['pending'] ?? 0) + ($st['waiting'] ?? 0), $c->status, $c->status_reason ? " ({$c->status_reason})" : '', json_encode($per)));
                $last = $sent;

                if ($this->option('scenario')) {
                    $drop = $numbers[1] ?? $numbers[0];
                    $act = function (string $key, int $at, callable $fn) use (&$done, &$events, $el) {
                        if ($el >= $at && ! isset($done[$key])) {
                            $done[$key] = true;
                            $events[] = ['t' => $el, 'event' => $key];
                            $this->warn("  >> {$key}");
                            $fn();
                        }
                    };
                    $act('cap_last_number_'.$cap.'_per_hour', 30, fn () => $cap > 0 && $numbers->last()->forceFill(['hourly_cap' => $cap])->save());
                    $act('drop_number_'.$drop->id, 120, fn () => $engine->disconnect($drop));
                    $act('reconnect_number_'.$drop->id, 240, fn () => $engine->reconnect($drop));
                    $act('pause_campaign', 360, fn () => $lifecycle->pause($c->fresh()));
                    $act('resume_campaign', 420, fn () => $lifecycle->resume($c->fresh()));
                }
                if (in_array($c->status, ['completed', 'cancelled'], true) || $el > 6 * 3600) {
                    break;
                }
            }

            $elapsed = microtime(true) - $start;
            $c->recount();
            $summary = [
                'campaign_id' => $c->id, 'recipients' => $c->total, 'numbers' => $numbers->count(), 'gap' => [(int) $this->option('min'), (int) $this->option('max')],
                'elapsed_s' => round($elapsed, 1), 'sent' => $c->sent, 'failed' => $c->failed, 'skipped' => $c->skipped, 'delivered' => $c->delivered, 'read' => $c->read,
                'throughput_per_min' => round(60 * $c->sent / max(1, $elapsed), 1), 'events' => $events,
                'duplicates' => Message::where('campaign_id', $c->id)->where('direction', 'out')->selectRaw('remote_phone, count(*) c')->groupBy('remote_phone')->havingRaw('count(*) > 1')->count(),
                'samples' => $samples,
            ];
            $this->info(json_encode(array_diff_key($summary, ['samples' => 1]), JSON_PRETTY_PRINT));
            if ($path = $this->option('report')) {
                file_put_contents($path, json_encode($summary, JSON_PRETTY_PRINT));
            }

            return self::SUCCESS;
        });
    }

    /** Follow a running campaign until it completes (e.g. after the monitor was interrupted); prints the summary. */
    private function watch(int $id, CurrentWorkspace $current): int
    {
        $ws = $this->workspace() ?? throw new \RuntimeException('Run setup first.');

        return $current->runAs($ws, function () use ($id) {
            $c = Campaign::findOrFail($id);
            $samples = [];
            $last = Message::where('campaign_id', $id)->where('direction', 'out')->count();
            $t0 = microtime(true);
            while (true) {
                sleep(30);
                $c->refresh();
                $sent = Message::where('campaign_id', $id)->where('direction', 'out')->count();
                $per = Message::where('campaign_id', $id)->where('direction', 'out')->selectRaw('wa_number_id, count(*) c')->groupBy('wa_number_id')->pluck('c', 'wa_number_id');
                $samples[] = ['t' => (int) (microtime(true) - $t0), 'sent' => $sent, 'per_number' => $per];
                $this->line(sprintf('%5ds  sent %6d (+%4d/30s)  %s%s  %s', (int) (microtime(true) - $t0), $sent, $sent - $last, $c->status, $c->status_reason ? " ({$c->status_reason})" : '', json_encode($per)));
                $last = $sent;
                if (in_array($c->status, ['completed', 'cancelled'], true)) {
                    break;
                }
            }
            $c->recount();
            $first = Message::where('campaign_id', $id)->where('direction', 'out')->min('created_at');
            $lastAt = Message::where('campaign_id', $id)->where('direction', 'out')->max('created_at');
            $this->info(json_encode([
                'campaign_id' => $id, 'recipients' => $c->total, 'sent' => $c->sent, 'failed' => $c->failed, 'delivered' => $c->delivered, 'read' => $c->read,
                'first_send' => $first, 'last_send' => $lastAt,
                'duplicates' => Message::where('campaign_id', $id)->where('direction', 'out')->selectRaw('remote_phone, count(*) c')->groupBy('remote_phone')->havingRaw('count(*) > 1')->count(),
                'per_number' => Message::where('campaign_id', $id)->where('direction', 'out')->selectRaw('wa_number_id, count(*) c')->groupBy('wa_number_id')->pluck('c', 'wa_number_id'),
            ], JSON_PRETTY_PRINT));

            return self::SUCCESS;
        });
    }

    /** Gaps between consecutive sends per number (seconds) for a campaign: min/mean/max/stdev + histogram. */
    private function gaps(int $id, CurrentWorkspace $current): int
    {
        $ws = $this->workspace() ?? throw new \RuntimeException('Run setup first.');

        return $current->runAs($ws, function () use ($id) {
            $rows = Message::where('campaign_id', $id)->where('direction', 'out')->orderBy('wa_number_id')->orderBy('id')->get(['wa_number_id', 'created_at']);
            foreach ($rows->groupBy('wa_number_id') as $nid => $msgs) {
                $t = $msgs->pluck('created_at')->map->getTimestamp()->values();
                $g = [];
                for ($i = 1; $i < $t->count(); $i++) {
                    $g[] = $t[$i] - $t[$i - 1];
                }
                if (! $g) {
                    continue;
                }
                $mean = array_sum($g) / count($g);
                $sd = sqrt(array_sum(array_map(fn ($x) => ($x - $mean) ** 2, $g)) / count($g));
                $hist = array_count_values(array_map(fn ($x) => min($x, 30), $g));
                ksort($hist);
                $this->line(sprintf('number %d: %d gaps, min %d s, mean %.2f s, max %d s, stdev %.2f, histogram %s', $nid, count($g), min($g), $mean, max($g), $sd, json_encode($hist)));
            }

            return self::SUCCESS;
        });
    }

    private function cleanup(): int
    {
        $ws = $this->workspace();
        if (! $ws) {
            return self::SUCCESS;
        }
        $ids = Campaign::withoutGlobalScopes()->where('workspace_id', $ws->id)->pluck('id');
        DB::table('messages')->where('workspace_id', $ws->id)->delete();
        DB::table('campaign_recipients')->whereIn('campaign_id', $ids)->delete();
        DB::table('campaigns')->whereIn('id', $ids)->delete();
        DB::table('conversations')->where('workspace_id', $ws->id)->delete();
        DB::table('contacts')->where('workspace_id', $ws->id)->delete();
        $this->info('Load-test campaigns, messages and contacts removed (workspace and numbers kept).');

        return self::SUCCESS;
    }
}
