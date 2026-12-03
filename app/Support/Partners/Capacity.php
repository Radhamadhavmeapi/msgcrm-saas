<?php

namespace App\Support\Partners;

use App\Models\User;
use App\Models\WaNumber;
use App\Notifications\AdminNotice;
use App\Support\Settings\RuntimeConfig;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

/**
 * Capacity guard: every connected number is a live WhatsApp session in the engine on this server.
 * New connections stop at whatsapp.max_live_sessions (existing sessions are never dropped); admins get
 * a bell + e-mail notice at 80% and at 100%.
 */
class Capacity
{
    public const LIVE_STATUSES = ['connected', 'connecting'];

    public static function live(): int
    {
        return WaNumber::withoutGlobalScopes()->whereNull('deleted_at')->whereIn('status', self::LIVE_STATUSES)->count();
    }

    public static function max(): int
    {
        return max(1, (int) (Settings::get('whatsapp.max_live_sessions') ?? 20));
    }

    /** May this number start (or restart) linking? A number that is already live never counts twice. */
    public static function allows(?WaNumber $number = null): bool
    {
        if ($number && in_array($number->status, self::LIVE_STATUSES, true)) {
            return true;
        }

        return self::live() < self::max();
    }

    /** @return array{live: int, max: int, pct: int} */
    public static function status(): array
    {
        $live = self::live();
        $max = self::max();

        return ['live' => $live, 'max' => $max, 'pct' => (int) floor($live * 100 / $max)];
    }

    /** Scheduled every 5 minutes: notice at 80% and at 100%, once per level until it drops below 80% again. */
    public static function check(): ?string
    {
        $s = self::status();
        $level = $s['pct'] >= 100 ? 'full' : ($s['pct'] >= 80 ? 'high' : null);
        $last = Cache::get('capacity:alerted');
        if (! $level) {
            Cache::forget('capacity:alerted');

            return null;
        }
        if ($last === $level || ($last === 'full' && $level === 'high')) {
            return null;
        }
        Cache::forever('capacity:alerted', $level);
        $title = $level === 'full' ? "WhatsApp capacity full: {$s['live']}/{$s['max']} live sessions" : "WhatsApp capacity at {$s['pct']}%: {$s['live']}/{$s['max']} live sessions";
        $body = $level === 'full' ? 'New number connections are paused for customers until a session ends or the limit is raised (Admin → Partners → Capacity).' : 'Plan more memory or raise the limit before it is full (Admin → Partners → Capacity).';
        rescue(fn () => RuntimeConfig::applyMail(), null, false);
        rescue(fn () => Notification::send(User::where('is_super_admin', true)->whereNull('suspended_at')->get(), new AdminNotice('capacity', $title, $body, '/admin/partners?tab=capacity')));

        return $level;
    }
}
