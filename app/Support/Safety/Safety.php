<?php

namespace App\Support\Safety;

use App\Models\Contact;
use App\Models\ContactIdentityChange;
use App\Models\Conversation;
use App\Models\Deal;
use App\Models\Message;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Support\Crm\CrmSettings;
use Illuminate\Support\Carbon;
use libphonenumber\PhoneNumberUtil;
use Throwable;

/**
 * Anti-fraud hints inside one workspace (never across customers), Settings → Safety (all on by default):
 *  name_mismatch   saved name and WhatsApp name clearly differ → "⚠ WhatsApp name: X"
 *  change_history  WhatsApp name / profile photo changes are recorded and shown
 *  risky_message   payment / UPI / bank / OTP / urgent-transfer request from a new or recently changed contact → red banner
 *  suspicious      new chat from a country code this workspace never chatted with, or a number it blocked before → flag
 *  known_customer  won (paid) deal, or 10+ messages over 30+ days → ✓ Known customer
 *  duplicate_photo a contact's profile photo matches another contact's (perceptual hash) → "Same photo as …"
 *  agent_prompt    sending bank details, UPI ID, OTP-like code or card number asks the sender to confirm first
 */
class Safety
{
    public const TOGGLES = ['name_mismatch', 'change_history', 'risky_message', 'suspicious', 'known_customer', 'duplicate_photo', 'agent_prompt'];

    public const NEW_DAYS = 7;

    public static function on(Workspace|int|null $ws, string $toggle): bool
    {
        if ($ws === null) {
            return false;
        }
        $id = $ws instanceof Workspace ? $ws->id : $ws;
        $memo = app('safety.memo'); // per request / per job (scoped binding), so setting changes apply at once
        if (! isset($memo[$id])) {
            $model = $ws instanceof Workspace ? $ws : Workspace::withoutGlobalScopes()->find($id);
            $s = $model ? (array) CrmSettings::get($model, 'safety') : [];
            $memo[$id] = collect(self::TOGGLES)->mapWithKeys(fn ($t) => [$t => (bool) ($s[$t] ?? true)])->all();
        }

        return $memo[$id][$toggle] ?? true;
    }

    public static function forget(): void
    {
        app('safety.memo')->exchangeArray([]);
    }

    /** Letters only, lower case, words of 2+ letters. @return list<string> */
    private static function words(string $s): array
    {
        $s = mb_strtolower(preg_replace('/[^\p{L}\s]+/u', ' ', $s) ?? '');

        return array_values(array_filter(preg_split('/\s+/u', $s) ?: [], fn ($w) => mb_strlen($w) >= 2));
    }

    /** "Clearly differ": no word in common (or one inside the other) and not just initials / honorifics. */
    public static function namesDiffer(?string $saved, ?string $wa): bool
    {
        $a = array_diff(self::words((string) $saved), ['mr', 'mrs', 'ms', 'dr', 'sir', 'ji', 'bhai', 'ben', 'sahab']);
        $b = array_diff(self::words((string) $wa), ['mr', 'mrs', 'ms', 'dr', 'sir', 'ji', 'bhai', 'ben', 'sahab']);
        if (! $a || ! $b) {
            return false;
        }
        foreach ($a as $x) {
            foreach ($b as $y) {
                if ($x === $y || (mb_strlen($x) >= 3 && mb_strlen($y) >= 3 && (str_contains($x, $y) || str_contains($y, $x)))) {
                    return false;
                }
                similar_text($x, $y, $pct);
                if (mb_strlen($x) >= 4 && mb_strlen($y) >= 4 && $pct >= 80) {
                    return false; // spelling variants: Mohammed / Mohammad
                }
            }
        }

        return true;
    }

    /** WhatsApp name to warn about, or null. */
    public static function nameMismatch(?Contact $c): ?string
    {
        if (! $c || ! $c->wa_name || $c->name_from_wa || ! self::on($c->workspace_id, 'name_mismatch')) {
            return null;
        }

        return self::namesDiffer($c->name, $c->wa_name) ? $c->wa_name : null;
    }

    /** Record a WhatsApp name or photo change (only when there was an earlier value). */
    public static function recordChange(Contact $c, string $field, ?string $old, ?string $new): void
    {
        if ($old === null || $old === '' || $old === $new || ! self::on($c->workspace_id, 'change_history')) {
            return;
        }
        ContactIdentityChange::withoutGlobalScopes()->create(['workspace_id' => $c->workspace_id, 'contact_id' => $c->id, 'field' => $field, 'old_value' => $old, 'new_value' => $new]);
    }

    /** @return array{name: ?string, photo: ?string} latest change times (ISO) */
    public static function lastChanges(Contact $c): array
    {
        if (! self::on($c->workspace_id, 'change_history')) {
            return ['name' => null, 'photo' => null];
        }
        $rows = ContactIdentityChange::withoutGlobalScopes()->where('contact_id', $c->id)->selectRaw('field, MAX(created_at) at')->groupBy('field')->pluck('at', 'field');

        return ['name' => isset($rows['name']) ? Carbon::parse($rows['name'])->toIso8601String() : null, 'photo' => isset($rows['photo']) ? Carbon::parse($rows['photo'])->toIso8601String() : null];
    }

    /** @return list<array{field: string, old: ?string, new: ?string, at: ?string}> */
    public static function history(Contact $c): array
    {
        if (! self::on($c->workspace_id, 'change_history')) {
            return [];
        }

        return ContactIdentityChange::withoutGlobalScopes()->where('contact_id', $c->id)->latest('id')->limit(20)->get()
            ->map(fn ($r) => ['field' => $r->field, 'old' => $r->field === 'name' ? $r->old_value : null, 'new' => $r->field === 'name' ? $r->new_value : null, 'at' => $r->created_at?->toIso8601String()])->all();
    }

    /** Payment / UPI / bank / OTP / urgent transfer request in a message. */
    public static function asksForMoneyOrOtp(?string $text): bool
    {
        $t = mb_strtolower((string) $text);
        if (trim($t) === '') {
            return false;
        }

        return (bool) preg_match('/\b(otp|one[\s-]?time[\s-]?password|verification code|upi|gpay|google pay|phonepe|phone pe|paytm|bhim|ifsc|bank (account|details|a\/c)|account (number|no)|a\/c no|send (me )?(money|payment|rs\.?|₹|\d)|transfer (the )?(money|amount|payment|rs|₹|\d)|urgent(ly)? (transfer|payment|money|need)|pay (now|urgently|immediately)|advance payment|card (number|details)|cvv|pin number|paise bhej|paisa bhej|paise transfer|turant bhej)\b/u', $t)
            || preg_match('/[a-z0-9.\-_]{2,}@(ok\w+|ybl|ibl|axl|upi|paytm|apl|yapl|sbi|icici|hdfcbank|axisbank|kotak)\b/', $t);
    }

    /** New contact (first chat < 7 days) or name / photo changed in the last 7 days. */
    public static function recentOrChanged(Contact $c): bool
    {
        $first = Message::withoutGlobalScopes()->where('workspace_id', $c->workspace_id)->where('remote_phone', $c->phone)->min('created_at');
        if (! $first || Carbon::parse($first)->gt(now()->subDays(self::NEW_DAYS))) {
            return true;
        }

        return ContactIdentityChange::withoutGlobalScopes()->where('contact_id', $c->id)->where('created_at', '>=', now()->subDays(self::NEW_DAYS))->exists();
    }

    /** Incoming message: flag the chat when a new / changed contact asks for payment or an OTP. */
    public static function onIncoming(Conversation $conv, Message $m, ?Contact $c): void
    {
        $ws = $conv->workspace_id;
        $dirty = false;

        if ($c && self::on($ws, 'risky_message') && self::asksForMoneyOrOtp($m->body) && self::recentOrChanged($c)) {
            $conv->forceFill(['risk_reason' => 'payment_otp', 'risk_at' => now()]);
            $dirty = true;
        }
        if ($conv->wasRecentlyCreated && ! $conv->suspicious && self::on($ws, 'suspicious') && ($why = self::suspicious($conv))) {
            $conv->forceFill(['suspicious' => $why]);
            $dirty = true;
        }
        $dirty && $conv->saveQuietly();

        if ($c && ! $c->known_customer_at && self::on($ws, 'known_customer') && self::isKnown($c)) {
            $c->forceFill(['known_customer_at' => now()])->saveQuietly();
        }
    }

    /** "foreign" = country code the workspace never chatted with before; "blocked" = blocked earlier. */
    public static function suspicious(Conversation $conv): ?string
    {
        $phone = (string) $conv->phone;
        $blocked = Contact::withoutGlobalScopes()->withTrashed()->where('workspace_id', $conv->workspace_id)->where('phone', $phone)->where('opt_out_source', 'blocked')->exists();
        if ($blocked) {
            return 'blocked';
        }
        $cc = self::countryCode($phone);
        if ($cc === null) {
            return null;
        }
        $home = self::countryCode((string) WaNumber::withoutGlobalScopes()->where('id', $conv->wa_number_id)->value('phone'));
        if ($home !== null && $cc === $home) {
            return null;
        }
        $seen = Conversation::withoutGlobalScopes()->where('workspace_id', $conv->workspace_id)->whereKeyNot($conv->id)->pluck('phone')
            ->contains(fn ($p) => self::countryCode((string) $p) === $cc);

        return $seen ? null : 'foreign';
    }

    public static function countryCode(string $phone): ?int
    {
        $digits = preg_replace('/\D+/', '', $phone);
        if (strlen($digits) < 8) {
            return null;
        }
        try {
            return PhoneNumberUtil::getInstance()->parse('+'.$digits, null)->getCountryCode();
        } catch (Throwable) {
            return null;
        }
    }

    /** Paid (won) deal, or 10+ messages spread over 30+ days. */
    public static function isKnown(Contact $c): bool
    {
        if (Deal::withoutGlobalScopes()->where('contact_id', $c->id)->where('status', 'won')->exists()) {
            return true;
        }
        $q = Message::withoutGlobalScopes()->where('workspace_id', $c->workspace_id)->where('remote_phone', $c->phone);
        $stats = $q->selectRaw('COUNT(*) n, MIN(created_at) first_at, MAX(created_at) last_at')->first();

        return $stats && (int) $stats->n >= 10 && $stats->first_at && Carbon::parse($stats->first_at)->diffInDays(Carbon::parse($stats->last_at)) >= 30;
    }

    /** 64-bit difference hash of an image (hex), or null. */
    public static function photoHash(string $bytes): ?string
    {
        $img = @imagecreatefromstring($bytes);
        if (! $img) {
            return null;
        }
        $small = imagecreatetruecolor(9, 8);
        imagecopyresampled($small, $img, 0, 0, 0, 0, 9, 8, imagesx($img), imagesy($img));
        $bits = '';
        for ($y = 0; $y < 8; $y++) {
            for ($x = 0; $x < 8; $x++) {
                $l = imagecolorat($small, $x, $y);
                $r = imagecolorat($small, $x + 1, $y);
                $lum = fn ($c) => (($c >> 16) & 0xFF) * 0.299 + (($c >> 8) & 0xFF) * 0.587 + ($c & 0xFF) * 0.114;
                $bits .= $lum($l) > $lum($r) ? '1' : '0';
            }
        }
        imagedestroy($img);
        imagedestroy($small);

        return str_pad(base_convert(substr($bits, 0, 32), 2, 16), 8, '0', STR_PAD_LEFT).str_pad(base_convert(substr($bits, 32), 2, 16), 8, '0', STR_PAD_LEFT);
    }

    public static function hamming(string $a, string $b): int
    {
        $d = 0;
        for ($i = 0; $i < 16; $i += 8) {
            $d += substr_count(decbin(hexdec(substr($a, $i, 8)) ^ hexdec(substr($b, $i, 8))), '1');
        }

        return $d;
    }

    /** Another contact (different number) in the same workspace with the same photo. */
    public static function photoMatch(Contact $c): ?Contact
    {
        if (! $c->wa_photo_hash || ! self::on($c->workspace_id, 'duplicate_photo') || $c->wa_photo_hash === '0000000000000000' || $c->wa_photo_hash === 'ffffffffffffffff') {
            return null;
        }
        $id = Contact::withoutGlobalScopes()->where('workspace_id', $c->workspace_id)->whereKeyNot($c->id)->where('phone', '!=', $c->phone)->whereNotNull('wa_photo_hash')
            ->get(['id', 'wa_photo_hash'])->first(fn ($o) => self::hamming($o->wa_photo_hash, $c->wa_photo_hash) <= 4)?->id;

        return $id ? Contact::withoutGlobalScopes()->find($id) : null;
    }

    /** Sensitive data in an outgoing text: bank account / IFSC, UPI ID, OTP-like code, card number. */
    public static function sensitiveOutgoing(?string $text): ?string
    {
        $t = (string) $text;
        if (trim($t) === '') {
            return null;
        }
        $lower = mb_strtolower($t);
        foreach ([...preg_match_all('/\b(?:\d[ -]?){13,19}\b/', $t, $m) ? $m[0] : []] as $cand) {
            if (self::luhn(preg_replace('/\D/', '', $cand))) {
                return 'card';
            }
        }
        if (preg_match('/\b[A-Z]{4}0[A-Z0-9]{6}\b/', strtoupper($t)) || preg_match('/\b(a\/c|account|acct|bank)\b[^\n]{0,30}\b\d{9,18}\b/i', $t)) {
            return 'bank';
        }
        if (preg_match('/[a-z0-9.\-_]{2,}@(ok\w+|ybl|ibl|axl|upi|paytm|apl|yapl|sbi|icici|hdfcbank|axisbank|kotak|barodampay|aubank|freecharge|jio|airtel|fbl|idfcbank|indus|rbl|pnb)\b/', $lower)) {
            return 'upi';
        }
        if (preg_match('/\b(otp|code|pin|password|verification)\b[^\n]{0,20}\b\d{4,8}\b/i', $t) || preg_match('/\b\d{4,8}\b[^\n]{0,20}\b(otp|verification code)\b/i', $t)) {
            return 'otp';
        }

        return null;
    }

    private static function luhn(string $n): bool
    {
        if (strlen($n) < 13 || strlen($n) > 19) {
            return false;
        }
        $sum = 0;
        $alt = false;
        for ($i = strlen($n) - 1; $i >= 0; $i--) {
            $d = (int) $n[$i];
            if ($alt) {
                $d *= 2;
                $d > 9 && $d -= 9;
            }
            $sum += $d;
            $alt = ! $alt;
        }

        return $sum % 10 === 0;
    }

    /** Cheap flags for chat-list rows (no queries beyond the memoised settings). @return array<string, mixed> */
    public static function flags(?Contact $c, ?Conversation $conv = null): array
    {
        $ws = $c?->workspace_id ?? $conv?->workspace_id;

        return [
            'name_mismatch' => self::nameMismatch($c),
            'risk' => $conv && $conv->risk_at && $conv->risk_at->gt(now()->subDays(self::NEW_DAYS)) && self::on($ws, 'risky_message') ? $conv->risk_reason : null,
            'suspicious' => $conv && self::on($ws, 'suspicious') ? $conv->suspicious : null,
            'known' => (bool) ($c?->known_customer_at && self::on($ws, 'known_customer')),
        ];
    }

    /** Everything the open chat header / contact card shows, incl. change history and same-photo match. @return array<string, mixed> */
    public static function card(?Contact $c, ?Conversation $conv = null): array
    {
        if ($c && ! $c->known_customer_at && self::on($c->workspace_id, 'known_customer') && self::isKnown($c)) {
            $c->forceFill(['known_customer_at' => now()])->saveQuietly();
        }
        $match = $c ? self::photoMatch($c) : null;

        return [
            ...self::flags($c, $conv),
            'changed' => $c ? self::lastChanges($c) : ['name' => null, 'photo' => null],
            'history' => $c ? self::history($c) : [],
            'photo_match' => $match ? ['id' => $match->id, 'name' => $match->name ?: $match->wa_name ?: '#'.$match->id] : null,
        ];
    }
}
