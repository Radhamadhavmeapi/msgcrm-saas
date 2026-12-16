<?php

namespace App\Support\Episodes;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Rebuilds the landing site (repo msgcrm-landing) with a GitHub repository_dispatch "episodes-updated". Changes queue
 * one request (episode_rebuilds); `episodes:work` sends it within a minute, so several edits close together share one
 * rebuild. "Rebuild now" sends at once. The token comes from .env (LANDING_DISPATCH_TOKEN) and is never logged or shown.
 */
class SiteRebuild
{
    public static function request(string $reason): int
    {
        $q = DB::table('episode_rebuilds')->where('status', 'queued')->orderBy('id')->first();
        if ($q) {
            DB::table('episode_rebuilds')->where('id', $q->id)->update(['reason' => Str::limit(trim(($q->reason ? $q->reason.'; ' : '').$reason), 490, '…'), 'updated_at' => now()]);

            return (int) $q->id;
        }

        return (int) DB::table('episode_rebuilds')->insertGetId(['reason' => Str::limit($reason, 490, '…'), 'status' => 'queued', 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Send the waiting request (if any). */
    public static function sendQueued(): ?string
    {
        $ids = DB::table('episode_rebuilds')->where('status', 'queued')->orderBy('id')->pluck('id');
        if ($ids->isEmpty()) {
            return null;
        }
        // Anything merged in by a race goes with the first one
        DB::table('episode_rebuilds')->whereIn('id', $ids->slice(1))->update(['status' => 'skipped', 'error' => 'merged', 'updated_at' => now()]);

        return self::send((int) $ids->first());
    }

    public static function now(string $reason): string
    {
        $id = (int) DB::table('episode_rebuilds')->insertGetId(['reason' => $reason, 'status' => 'queued', 'created_at' => now(), 'updated_at' => now()]);

        return self::send($id);
    }

    private static function send(int $id): string
    {
        $row = DB::table('episode_rebuilds')->find($id);
        $token = (string) config('msgsaas.landing.token');
        $repo = (string) config('msgsaas.landing.repo');
        if ($token === '' || $repo === '') {
            DB::table('episode_rebuilds')->where('id', $id)->update(['status' => 'skipped', 'error' => 'No LANDING_DISPATCH_TOKEN in .env', 'updated_at' => now()]);

            return 'skipped';
        }
        try {
            $r = Http::withToken($token)->acceptJson()->withHeaders(['X-GitHub-Api-Version' => '2022-11-28'])->timeout(15)
                ->post("https://api.github.com/repos/{$repo}/dispatches", [
                    'event_type' => (string) config('msgsaas.landing.event', 'episodes-updated'),
                    'client_payload' => ['reason' => Str::limit((string) $row->reason, 200, '…'), 'at' => now()->toIso8601String()],
                ]);
            $ok = $r->status() === 204;
            $error = $ok ? null : 'GitHub '.$r->status().': '.Str::limit((string) ($r->json('message') ?? ''), 200);
        } catch (\Throwable $e) {
            $ok = false;
            $error = Str::limit(str_replace($token, '***', $e->getMessage()), 300);
        }
        DB::table('episode_rebuilds')->where('id', $id)->update(['status' => $ok ? 'sent' : 'failed', 'error' => $error, 'sent_at' => $ok ? now() : null, 'updated_at' => now()]);
        Cache::forget('episodes:landing-run');

        return $ok ? 'sent' : 'failed';
    }

    /**
     * For the admin bar: the last request we sent and the landing repo's latest dispatch-run (cached 30 s).
     *
     * @return array<string, mixed>
     */
    public static function status(): array
    {
        $last = DB::table('episode_rebuilds')->orderByDesc('id')->first();
        $lastSent = DB::table('episode_rebuilds')->where('status', 'sent')->orderByDesc('id')->value('sent_at');
        $token = (string) config('msgsaas.landing.token');
        $run = $token === '' ? null : Cache::remember('episodes:landing-run', 30, function () use ($token) {
            try {
                $r = Http::withToken($token)->acceptJson()->timeout(8)
                    ->get('https://api.github.com/repos/'.config('msgsaas.landing.repo').'/actions/runs', ['event' => 'repository_dispatch', 'per_page' => 1]);
                $w = $r->successful() ? ($r->json('workflow_runs.0') ?? null) : null;

                return $w ? ['status' => $w['status'], 'conclusion' => $w['conclusion'], 'url' => $w['html_url'], 'updated_at' => $w['updated_at'], 'name' => $w['name'] ?? null] : null;
            } catch (\Throwable) {
                return null;
            }
        });

        return [
            'configured' => $token !== '',
            'repo' => (string) config('msgsaas.landing.repo'),
            'last' => $last ? ['status' => $last->status, 'reason' => $last->reason, 'error' => $last->error, 'at' => Carbon::parse($last->updated_at)->setTimezone(Episodes::TZ)->toIso8601String()] : null,
            'last_sent_at' => $lastSent ? Carbon::parse($lastSent)->setTimezone(Episodes::TZ)->toIso8601String() : null,
            'run' => $run,
        ];
    }
}
