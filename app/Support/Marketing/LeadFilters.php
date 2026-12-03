<?php

namespace App\Support\Marketing;

use App\Models\MarketingLead;
use Illuminate\Database\Eloquent\Builder;

/** Filters shared by Admin → Marketing leads and its CSV / Excel export. */
class LeadFilters
{
    public const KEYS = ['status', 'form', 'ad', 'business_type', 'from', 'to', 'search'];

    /** @param array<string, mixed> $f */
    public static function query(array $f): Builder
    {
        $search = trim((string) ($f['search'] ?? ''));

        return MarketingLead::query()
            ->when(in_array($f['status'] ?? null, ['qualified', 'not_fit'], true), fn ($q) => $q->where('status', $f['status']))
            ->when(in_array($f['form'] ?? null, LeadIntake::FORMS, true), fn ($q) => $q->where('form', $f['form']))
            ->when(($f['ad'] ?? '') !== '', fn ($q) => $f['ad'] === '(none)' ? $q->whereNull('ad_name') : $q->where('ad_name', $f['ad']))
            ->when(($f['business_type'] ?? '') !== '', fn ($q) => $q->where('business_type', $f['business_type']))
            ->when(! empty($f['from']), fn ($q) => $q->where('created_at', '>=', $f['from']))
            ->when(! empty($f['to']), fn ($q) => $q->where('created_at', '<=', $f['to'].' 23:59:59'))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('business_name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")->orWhere('phone', 'like', '%'.preg_replace('/\D/', '', $search).'%')));
    }

    /** @param array<string, mixed> $input @return array<string, string> */
    public static function from(array $input): array
    {
        $out = [];
        foreach (self::KEYS as $k) {
            $v = trim((string) ($input[$k] ?? ''));
            if ($v !== '' && (! in_array($k, ['from', 'to'], true) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $v))) {
                $out[$k] = mb_substr($v, 0, 200);
            }
        }

        return $out;
    }
}
