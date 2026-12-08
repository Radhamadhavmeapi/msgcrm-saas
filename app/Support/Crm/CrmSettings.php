<?php

namespace App\Support\Crm;

use App\Models\Workspace;

/**
 * Workspace CRM settings (workspaces.crm_settings), merged over defaults:
 *  currency, won/lost reasons, lead-score rules + hot/warm thresholds, Live Chat SLA targets,
 *  CSAT survey, round-robin assignment, quotation terms, contact-stage ↔ deal sync rules.
 */
class CrmSettings
{
    public const DEFAULTS = [
        'currency' => 'INR',
        'won_reasons' => ['Price', 'Product fit', 'Relationship', 'Fast response'],
        'lost_reasons' => ['Too expensive', 'Chose a competitor', 'No response', 'Not the right time', 'Not a fit'],
        'score' => [
            'replied' => 20,          // has ever messaged us
            'replied_recent' => 15,   // messaged us in the last 7 days
            'clicked_link' => 10,     // came in through a click-to-chat link, QR code or website widget
            'form' => 15,             // filled a chat form
            'deal_value_per' => 10000, // +1 point per this much open deal value (₹)
            'deal_value_max' => 30,
            'recency_days' => 30,     // no message for this many days ...
            'recency_penalty' => 20,  // ... costs this many points
            'hot' => 60,
            'warm' => 30,
        ],
        'sla' => ['first_response_minutes' => 15, 'resolution_hours' => 24],
        'csat' => ['enabled' => false, 'message' => 'Thanks for chatting with us! How would you rate our help? Reply with a number from 1 (poor) to 5 (excellent).', 'thanks' => 'Thank you for your feedback!'],
        'round_robin' => ['enabled' => false],
        // Settings → Team: agents see "+91 98XXX XX215" (owner/admin/manager see full numbers); managers may export when allowed.
        'team' => ['mask_numbers' => true, 'manager_export' => false],
        // Settings → Safety: anti-fraud hints, all on by default (Support\Safety\Safety).
        'safety' => ['name_mismatch' => true, 'change_history' => true, 'risky_message' => true, 'suspicious' => true, 'known_customer' => true, 'duplicate_photo' => true, 'agent_prompt' => true],
        'quotation' => ['validity_days' => 15, 'terms' => 'Prices include GST where shown. Valid for the period above.', 'logo_media_id' => null],
        // Contact stage ↔ deal sync (StageSync). inactive_days 0 = off.
        'stage_sync' => ['enabled' => true, 'prospect_on_deal' => true, 'customer_on_won' => true, 'lead_on_all_lost' => true, 'inactive_days' => 0],
        // Settings → WhatsApp: "typing…" before automatic replies / while agents type, blue ticks when a chat is opened.
        // interactive: auto (native, text menu if refused) | text | native — see Support\Messaging\Interactive.
        'whatsapp' => ['typing_auto' => true, 'typing_agents' => true, 'read_receipts' => true, 'interactive' => 'text'], // text menus by default: on QR-linked numbers WhatsApp may accept native menus the phone never shows
    ];

    /** @return array<string, mixed> */
    public static function for(Workspace $ws): array
    {
        $s = $ws->crm_settings ?? [];
        $out = self::DEFAULTS;
        foreach ($s as $k => $v) {
            $out[$k] = is_array($v) && isset(self::DEFAULTS[$k]) && is_array(self::DEFAULTS[$k]) && ! array_is_list(self::DEFAULTS[$k]) ? [...self::DEFAULTS[$k], ...$v] : $v;
        }

        return $out;
    }

    public static function get(Workspace $ws, string $key): mixed
    {
        return data_get(self::for($ws), $key);
    }

    /** Validation rules for the settings form. @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'currency' => ['required', 'string', 'size:3', 'alpha'],
            'won_reasons' => ['array', 'max:20'], 'won_reasons.*' => ['nullable', 'string', 'max:120'],
            'lost_reasons' => ['array', 'max:20'], 'lost_reasons.*' => ['nullable', 'string', 'max:120'],
            'score' => ['array'], 'score.*' => ['integer', 'min:0', 'max:10000000'],
            'sla.first_response_minutes' => ['integer', 'min:1', 'max:10080'],
            'sla.resolution_hours' => ['integer', 'min:1', 'max:720'],
            'csat.enabled' => ['boolean'], 'csat.message' => ['string', 'max:500'], 'csat.thanks' => ['string', 'max:300'],
            'round_robin.enabled' => ['boolean'],
            'team.mask_numbers' => ['boolean'], 'team.manager_export' => ['boolean'],
            'quotation.validity_days' => ['integer', 'min:1', 'max:365'], 'quotation.terms' => ['nullable', 'string', 'max:2000'],
            'stage_sync.enabled' => ['boolean'], 'stage_sync.prospect_on_deal' => ['boolean'], 'stage_sync.customer_on_won' => ['boolean'],
            'stage_sync.lead_on_all_lost' => ['boolean'], 'stage_sync.inactive_days' => ['integer', 'min:0', 'max:365'],
            'whatsapp.typing_auto' => ['boolean'], 'whatsapp.typing_agents' => ['boolean'], 'whatsapp.read_receipts' => ['boolean'], 'whatsapp.interactive' => ['in:auto,text,native'],
        ];
    }
}
