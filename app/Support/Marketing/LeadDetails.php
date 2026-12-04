<?php

namespace App\Support\Marketing;

use App\Models\Contact;
use App\Models\MarketingLead;
use Illuminate\Support\Str;

/**
 * A marketing-site lead as a tidy key–value card (contact drawer/page, deal drawer, Admin → Marketing leads):
 * short labels for the ad, campaign and page, services as a list, and the raw UTM/URL values kept apart for the
 * "Show tracking details" expander. The front end renders it with components/crm/lead-details.tsx, which can also
 * read the older plain-text lead note (LeadCrm::summary) for contacts without a stored lead.
 */
class LeadDetails
{
    /** The latest lead linked to this contact in its workspace, or null. @return array<string, mixed>|null */
    public static function forContact(Contact $c): ?array
    {
        $lead = MarketingLead::where('workspace_id', $c->workspace_id)->where('contact_id', $c->id)->latest('id')->first();

        return $lead ? self::of($lead) : null;
    }

    /** @return array<string, mixed> */
    public static function of(MarketingLead $l): array
    {
        $partner = $l->form === 'partner';
        $source = mb_strtolower((string) $l->utm_source);
        $meta = $l->fbclid || in_array($source, ['fb', 'facebook', 'ig', 'instagram', 'meta', 'an', 'msg'], true);

        return [
            'id' => $l->id,
            'form' => $partner ? 'Partner / agency' : 'Demo request',
            'business' => $partner ? ($l->agency_name ?: $l->business_name) : $l->business_name,
            'business_type' => $l->business_type ? Str::headline(str_replace('_', ' ', (string) $l->business_type)) : null,
            'city' => $l->city,
            'clients' => $l->clients_count,
            'team_size' => $l->team_size,
            'monthly_customers' => $l->monthly_customers,
            'website' => $l->website,
            'partner_plan' => $l->partner_plan ? Str::headline(str_replace(['-', '_'], ' ', (string) $l->partner_plan)) : null,
            'services' => self::list($l->services),
            'interests' => self::list($l->interests),
            'message' => $l->message,
            'ad' => $l->ad_name ? ($meta ? 'Meta ad · ' : 'Ad · ').$l->ad_name : null,
            'campaign' => $l->utm_campaign ? self::humanize($l->utm_campaign) : null,
            'page' => self::pageLabel($l->page_url),
            'source' => $l->ad_name ? 'ad' : ($partner ? 'partner' : ($l->utm_source ? 'utm' : 'organic')),
            'tracking' => array_filter([
                'utm_source' => $l->utm_source, 'utm_medium' => $l->utm_medium, 'utm_campaign' => $l->utm_campaign,
                'utm_content' => $l->utm_content, 'utm_term' => $l->utm_term, 'fbclid' => $l->fbclid, 'page_url' => $l->page_url,
            ], fn ($v) => $v !== null && $v !== ''),
            'created_at' => $l->created_at?->toIso8601String(),
        ];
    }

    /** @return list<string> "digital_marketing" → "digital marketing" */
    private static function list(mixed $v): array
    {
        return collect((array) $v)->map(fn ($x) => trim(str_replace('_', ' ', (string) $x)))->filter()->values()->all();
    }

    private static function humanize(string $v): string
    {
        $v = trim(urldecode($v));

        return Str::limit(str_contains($v, ' ') ? $v : str_replace(['_', '+'], ' ', $v), 80);
    }

    /** "https://msgcrm.in/partners?utm_…" → "msgcrm.in/partners". */
    public static function pageLabel(?string $url): ?string
    {
        if (! $url) {
            return null;
        }
        $p = parse_url($url);
        if (! $p || empty($p['host'])) {
            return Str::limit($url, 60);
        }

        return Str::limit(preg_replace('/^www\./', '', $p['host']).rtrim($p['path'] ?? '', '/'), 60);
    }
}
