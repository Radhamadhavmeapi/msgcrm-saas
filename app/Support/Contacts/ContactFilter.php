<?php

namespace App\Support\Contacts;

use App\Support\Crm\CrmSettings;
use App\Support\Tenancy\CurrentWorkspace;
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
    public const KEYS = ['search', 'tags', 'stage', 'owner', 'status', 'whatsapp', 'last_message', 'replied', 'field', 'field_value', 'created_from', 'created_to',
        'not_replied_days', 'heat', 'no_deal', 'has_open_deal', 'overdue_tasks', 'source', 'company_id', 'score_min',
        'unread', 'no_activity_days', 'pipeline', 'lead_source'];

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
            if ($key === 'owner' && $v === 'me') {
                $v = (string) auth()->id();
            }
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

        // Smart filters (Batch B).
        if (is_numeric($f['not_replied_days'] ?? null) && (int) $f['not_replied_days'] > 0) {
            $since = now()->subDays((int) $f['not_replied_days']);
            $q->where(fn ($w) => $w->whereNull('last_incoming_at')->orWhere('last_incoming_at', '<', $since));
        }
        if (in_array($f['heat'] ?? null, ['hot', 'warm', 'cold'], true)) {
            $ws = app(CurrentWorkspace::class)->get();
            $rules = $ws ? CrmSettings::get($ws, 'score') : CrmSettings::DEFAULTS['score'];
            match ($f['heat']) {
                'hot' => $q->where('score', '>=', (int) $rules['hot']),
                'warm' => $q->where('score', '>=', (int) $rules['warm'])->where('score', '<', (int) $rules['hot']),
                default => $q->where('score', '<', (int) $rules['warm']),
            };
        }
        is_numeric($f['score_min'] ?? null) && $q->where('score', '>=', (int) $f['score_min']);
        if (! empty($f['no_deal'])) {
            $q->whereNotExists(fn ($s) => $s->select(DB::raw(1))->from('deals')->whereColumn('deals.contact_id', 'contacts.id')->whereNull('deals.deleted_at'));
        }
        if (! empty($f['has_open_deal'])) {
            $q->whereExists(fn ($s) => $s->select(DB::raw(1))->from('deals')->whereColumn('deals.contact_id', 'contacts.id')->where('deals.status', 'open')->whereNull('deals.deleted_at'));
        }
        if (! empty($f['overdue_tasks'])) {
            $q->whereExists(fn ($s) => $s->select(DB::raw(1))->from('contact_tasks')->whereColumn('contact_tasks.contact_id', 'contacts.id')->whereNull('contact_tasks.done_at')->where('contact_tasks.due_at', '<', now()));
        }
        if (! empty($f['source']) && preg_match('/^[a-z_]{1,32}$/', (string) $f['source'])) {
            $q->where('source', $f['source']);
        }
        is_numeric($f['company_id'] ?? null) && $q->where('company_id', (int) $f['company_id']);

        // Contacts ↔ deals board filters.
        if (! empty($f['unread'])) {
            $q->whereExists(fn ($s) => $s->select(DB::raw(1))->from('conversations')->whereColumn('conversations.contact_id', 'contacts.id')->where('conversations.unread_count', '>', 0));
        }
        if (is_numeric($f['no_activity_days'] ?? null) && (int) $f['no_activity_days'] > 0) {
            $since = now()->subDays((int) $f['no_activity_days']);
            $q->where('contacts.created_at', '<', $since)->where(fn ($w) => $w->whereNull('last_message_at')->orWhere('last_message_at', '<', $since));
        }
        if (is_numeric($f['pipeline'] ?? null)) {
            $q->whereExists(fn ($s) => $s->select(DB::raw(1))->from('deals')->whereColumn('deals.contact_id', 'contacts.id')->where('deals.pipeline_id', (int) $f['pipeline'])->where('deals.status', 'open')->whereNull('deals.deleted_at'));
        }
        if (! empty($f['lead_source']) && ($leads = self::leadSource((string) $f['lead_source']))) {
            $q->whereIn('contacts.id', $leads);
        }

        return $q;
    }

    /**
     * Marketing-site leads by where they came from ("ad", "ad:<ad name>", "organic", "partner"): a sub-query of
     * contact ids in the current workspace, or null for an unknown value.
     */
    public static function leadSource(string $v): ?\Closure
    {
        $ws = app(CurrentWorkspace::class)->id();
        if (! $ws || ! preg_match('/^(ad|ad:.{1,191}|organic|partner)$/u', $v)) {
            return null;
        }

        return function ($s) use ($v, $ws) {
            $s->select('contact_id')->from('marketing_leads')->where('workspace_id', $ws)->whereNotNull('contact_id');
            match (true) {
                $v === 'partner' => $s->where('form', 'partner'),
                $v === 'organic' => $s->where('form', '!=', 'partner')->whereNull('ad_name'),
                $v === 'ad' => $s->whereNotNull('ad_name'),
                default => $s->where('ad_name', substr($v, 3)),
            };
        };
    }

    /** Lead-source choices for the board filters (only where this workspace has marketing leads). @return list<array{value: string, label: string}> */
    public static function leadSourceOptions(): array
    {
        $ws = app(CurrentWorkspace::class)->id();
        if (! $ws || ! DB::table('marketing_leads')->where('workspace_id', $ws)->exists()) {
            return [];
        }
        $ads = DB::table('marketing_leads')->where('workspace_id', $ws)->whereNotNull('ad_name')->distinct()->orderBy('ad_name')->limit(30)->pluck('ad_name');

        return [
            ['value' => 'organic', 'label' => 'Organic (website)'],
            ['value' => 'partner', 'label' => 'Partner applications'],
            ['value' => 'ad', 'label' => 'Any ad'],
            ...$ads->map(fn ($a) => ['value' => 'ad:'.$a, 'label' => 'Ad: '.$a])->all(),
        ];
    }

    /** @return array<string, mixed> only known, non-empty keys */
    public static function clean(array $input): array
    {
        return array_filter(array_intersect_key($input, array_flip(self::KEYS)), fn ($v) => $v !== null && $v !== '' && $v !== []);
    }
}
