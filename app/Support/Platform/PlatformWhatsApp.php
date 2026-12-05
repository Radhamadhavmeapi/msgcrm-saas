<?php

namespace App\Support\Platform;

use App\Models\User;
use App\Models\WaNumber;
use App\Support\AdminAlerts\AdminAlerts;
use App\Support\Settings\Settings;
use Illuminate\Support\Collection;

/**
 * The "Platform WhatsApp number" (Admin → System → Admin alerts → Senders): the ONE number every
 * platform-originated WhatsApp message goes out from: admin alerts, follow-ups (manual, bulk, automation),
 * billing renewal / expiry notices and WhatsApp copies of notifications (Settings → Notifications).
 * Customer workspaces' own campaigns and chats never use it.
 *
 *  - main: admin_alerts.sender_number_id (unset = platform WhatsApp is off; callers fall back to e-mail);
 *  - fallback: admin_alerts.fallback_number_id, used only while the main number is not connected;
 *  - neither connected: active() is null and callers fall back to e-mail as before.
 *
 * Choices are the numbers in the workspaces owned by the master admin account (MASTER_EMAIL).
 */
class PlatformWhatsApp
{
    public const MASTER_EMAIL = 'superadmin@msgcrm.in';

    public const MAIN = 'admin_alerts.sender_number_id';

    public const FALLBACK = 'admin_alerts.fallback_number_id';

    public static function mainId(): int
    {
        return (int) Settings::get(self::MAIN);
    }

    public static function fallbackId(): int
    {
        $id = (int) Settings::get(self::FALLBACK);

        return $id === self::mainId() ? 0 : $id;
    }

    /** A main number is chosen (platform WhatsApp is on, even while it is disconnected). */
    public static function configured(): bool
    {
        return self::mainId() > 0;
    }

    public static function main(): ?WaNumber
    {
        return self::find(self::mainId());
    }

    public static function fallback(): ?WaNumber
    {
        return self::find(self::fallbackId());
    }

    /** The number to send from now: the main one if connected, else the fallback if connected, else null (= e-mail). */
    public static function active(): ?WaNumber
    {
        if (! self::configured()) {
            return null;
        }
        foreach ([self::main(), self::fallback()] as $n) {
            if ($n?->status === 'connected') {
                return $n;
            }
        }

        return null;
    }

    /** Is this phone (digits) the main or fallback sender? Senders never message themselves. */
    public static function isSenderPhone(?string $phone): bool
    {
        $digits = preg_replace('/\D/', '', (string) $phone);

        return $digits !== '' && collect([self::main(), self::fallback()])->filter()
            ->contains(fn (WaNumber $n) => preg_replace('/\D/', '', (string) $n->phone) === $digits);
    }

    /**
     * Numbers in the workspaces owned by the master admin account (connected or not; only connected ones can be chosen).
     *
     * @return Collection<int, WaNumber>
     */
    public static function choices(): Collection
    {
        $owner = User::where('email', self::MASTER_EMAIL)->value('id');
        if (! $owner) {
            return collect();
        }

        return WaNumber::withoutGlobalScopes()->with('workspace:id,name')->whereNull('deleted_at')
            ->whereIn('workspace_id', fn ($q) => $q->select('id')->from('workspaces')->where('owner_id', $owner))
            ->orderBy('id')->get();
    }

    /** @return array{id: int, name: ?string, phone: ?string, label: string, status: string}|null */
    public static function describe(?WaNumber $n): ?array
    {
        if (! $n) {
            return null;
        }
        $phone = $n->phone ? AdminAlerts::prettyPhone($n->phone) : null;

        return ['id' => $n->id, 'name' => $n->name, 'phone' => $phone, 'label' => trim(($n->name ?: '').' '.($phone ?? '')), 'status' => $n->status];
    }

    private static function find(int $id): ?WaNumber
    {
        return $id > 0 ? WaNumber::withoutGlobalScopes()->whereNull('deleted_at')->find($id) : null;
    }
}
