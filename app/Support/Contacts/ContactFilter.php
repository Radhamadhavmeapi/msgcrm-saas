<?php

namespace App\Support\Contacts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * One filter language for the contacts list, exports, bulk "all matching" and dynamic segments.
 *
 * Keys: search, tags (ids, any), stage (id | "none"), owner (id | "none"), status (subscribed |
 * opted_out), whatsapp (yes | no | unknown), last_message (within:N | older:N | never, days),
 * replied (yes | no), field (key) + field_value, created_from, created_to.
 */
class ContactFilter
{
    public const KEYS = ['search', 'tags', 'stage', 'owner', 'status', 'whatsapp', 'last_message', 'replied', 'field', 'field_value', 'created_from', 'created_to'];

    /** @param array<string, mixed> $f */
    public static function apply(Builder $q, array $f): Builder
    {
        if (($s = trim((string) ($f['search'] ?? ''))) !== '') {
            $digits = preg_replace('/\D/', '', $s);
            $q->where(function (Builder $w) use ($s, $digits) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $s).'%';
                $w->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('company', 'like', $like);
                if (strlen($digits) >= 3) {
                    $w->orWhere('phone', 'like', '%'.$digits.'%');
                }
            });
        }

        $tags = array_values(array_filter(array_map('intval', (array) ($f['tags'] ?? []))));
        if ($tags) {
            $q->whereIn('contacts.id', fn ($s) => $s->select('contact_id')->from('contact_tag')->whereIn('tag_id', $tags));
        }

        foreach (['stage' => 'lifecycle_stage_id', 'owner' => 'owner_id'] as $key => $col) {
            $v = $f[$key] ?? null;
            if ($v === 'none') {
                $q->whereNull($col);
            } elseif (is_numeric($v)) {
                $q->where($col, (int) $v);
            }
        }

        match ($f['status'] ?? null) {
            'opted_out' => $q->whereNotNull('opted_out_at'),
            'subscribed' => $q->whereNull('opted_out_at'),
            default => null,
        };

        match ($f['whatsapp'] ?? null) {
            'yes' => $q->where('on_whatsapp', true),
            'no' => $q->where('on_whatsapp', false),
            'unknown' => $q->whereNull('on_whatsapp'),
            default => null,
        };

        $lm = (string) ($f['last_message'] ?? '');
        if ($lm === 'never') {
            $q->whereNull('last_message_at');
        } elseif (preg_match('/^(within|older):(\d{1,4})$/', $lm, $m)) {
            $m[1] === 'within' ? $q->where('last_message_at', '>=', now()->subDays((int) $m[2])) : $q->where(fn ($w) => $w->whereNull('last_message_at')->orWhere('last_message_at', '<', now()->subDays((int) $m[2])));
        }

        if (in_array($f['replied'] ?? null, ['yes', 'no'], true)) {
            $sub = fn ($s) => $s->select(DB::raw(1))->from('messages')->whereColumn('messages.contact_id', 'contacts.id')->where('messages.direction', 'in');
            $f['replied'] === 'yes' ? $q->whereExists($sub) : $q->whereNotExists($sub);
        }

        if (! empty($f['field']) && preg_match('/^[a-z0-9_]{1,50}$/', (string) $f['field'])) {
            $path = '$.'.$f['field'];
            $val = $f['field_value'] ?? null;
            ($val === null || $val === '')
                ? $q->whereNotNull(DB::raw("json_extract(custom_fields, '{$path}')"))
                : $q->where('custom_fields->'.$f['field'], is_numeric($val) ? $val + 0 : $val);
        }

        if (! empty($f['created_from']) && strtotime((string) $f['created_from'])) {
            $q->where('contacts.created_at', '>=', date('Y-m-d 00:00:00', strtotime((string) $f['created_from'])));
        }
        if (! empty($f['created_to']) && strtotime((string) $f['created_to'])) {
            $q->where('contacts.created_at', '<=', date('Y-m-d 23:59:59', strtotime((string) $f['created_to'])));
        }

        return $q;
    }

    /** @return array<string, mixed> only known, non-empty keys */
    public static function clean(array $input): array
    {
        return array_filter(array_intersect_key($input, array_flip(self::KEYS)), fn ($v) => $v !== null && $v !== '' && $v !== []);
    }
}
