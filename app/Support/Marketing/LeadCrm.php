<?php

namespace App\Support\Marketing;

use App\Models\Contact;
use App\Models\ContactNote;
use App\Models\Deal;
use App\Models\MarketingLead;
use App\Models\Pipeline;
use App\Models\PushSubscription;
use App\Models\Tag;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\MarketingLeadNotification;
use App\Support\Crm\CrmSettings;
use App\Support\Push\WebPushSender;
use App\Support\Settings\RuntimeConfig;
use App\Support\Settings\Settings;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

/**
 * Qualified leads go into the platform's own workspace (Admin → Settings → Marketing leads): contact
 * (found by phone or created), tags, a note with every answer, and a deal in "Demo requests" /
 * "Partner leads" at stage "New" (pipeline and stage are created on first use). Nothing is sent
 * on WhatsApp: creating contacts and deals runs no messaging automation.
 */
class LeadCrm
{
    public static function push(MarketingLead $lead): void
    {
        $ws = Workspace::find((int) Settings::get('marketing.workspace_id'));
        if (! $ws) {
            $lead->update(['checks' => [...(array) $lead->checks, 'crm' => 'no_workspace']]);

            return;
        }

        app(CurrentWorkspace::class)->runAs($ws, function () use ($lead, $ws) {
            $pipeline = self::pipeline($lead->form === 'partner' ? (string) Settings::get('marketing.partner_pipeline') : (string) Settings::get('marketing.demo_pipeline'));
            $stageName = trim((string) Settings::get('marketing.stage')) ?: 'New';
            $stage = $pipeline->stages()->whereRaw('LOWER(name) = ?', [mb_strtolower($stageName)])->first()
                ?? $pipeline->stages()->create(['name' => $stageName, 'color' => '#0ea5e9', 'probability' => 10, 'type' => 'open', 'sort' => -1]);

            $contact = Contact::withTrashed()->where('phone', $lead->phone)->first();
            if ($contact?->trashed()) {
                $contact->restore();
            }
            $contact ??= Contact::create(['phone' => $lead->phone, 'name' => $lead->name, 'email' => $lead->email, 'company' => $lead->business_name, 'source' => 'form']);
            $contact->forceFill(array_filter([
                'name' => $contact->name ?: $lead->name,
                'email' => $contact->email ?: $lead->email,
                'company' => $contact->company ?: $lead->business_name,
            ]))->save();

            $tags = collect(self::tagNames($lead))->map(fn ($n) => Tag::firstOrCreate(['name' => $n])->id);
            $contact->tags()->syncWithoutDetaching($tags);

            ContactNote::create(['contact_id' => $contact->id, 'body' => self::summary($lead)]);

            $deal = Deal::create([
                'pipeline_id' => $pipeline->id, 'stage_id' => $stage->id, 'contact_id' => $contact->id,
                'title' => Str::limit(($lead->form === 'partner' ? 'Partner: ' : 'Demo: ').$lead->business_name, 180, ''),
                'value' => 0, 'currency' => CrmSettings::get($ws, 'currency'), 'status' => 'open', 'source' => 'form',
                'owner_id' => $ws->owner_id, 'stage_entered_at' => now(), 'probability' => $stage->probability,
            ]);
            $deal->tags()->syncWithoutDetaching($tags);
            $deal->log('created', ['stage' => $stage->name, 'source' => 'marketing site'], $ws->owner_id);

            $lead->update(['workspace_id' => $ws->id, 'contact_id' => $contact->id, 'deal_id' => $deal->id]);
        });
    }

    /** In-app + email + browser push to super admins (Admin → Settings → Marketing leads → alerts). */
    public static function alert(MarketingLead $lead): void
    {
        if (! Settings::get('marketing.alerts')) {
            return;
        }
        $admins = User::where('is_super_admin', true)->whereNull('suspended_at')->get();
        $title = ($lead->form === 'partner' ? 'New partner lead: ' : 'New demo request: ').$lead->business_name;
        $body = trim("{$lead->name} · {$lead->business_type}".($lead->city ? " · {$lead->city}" : '').($lead->ad_name ? " · ad: {$lead->ad_name}" : ''));
        $url = '/admin/marketing-leads?lead='.$lead->id;

        rescue(fn () => RuntimeConfig::applyMail(), null, false);
        try {
            Notification::send($admins, new MarketingLeadNotification('marketing_lead', $title, $body, $url));
        } catch (Throwable $e) {
            report($e);
        }
        try {
            app(WebPushSender::class)->send(PushSubscription::whereIn('user_id', $admins->pluck('id'))->get(), ['title' => $title, 'body' => $body, 'url' => $url, 'tag' => 'lead-'.$lead->id]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    private static function pipeline(string $name): Pipeline
    {
        $name = trim($name) ?: 'Demo requests';
        if ($p = Pipeline::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first()) {
            return $p;
        }
        $p = Pipeline::create(['name' => $name, 'sort' => (int) Pipeline::max('sort') + 1]);
        $stage = trim((string) Settings::get('marketing.stage')) ?: 'New';
        foreach ([[$stage, '#0ea5e9', 10, 'open'], ['Contacted', '#6366f1', 30, 'open'], ['Demo done', '#8b5cf6', 60, 'open'], ['Won', '#10b981', 100, 'won'], ['Lost', '#64748b', 0, 'lost']] as $i => [$n, $c, $prob, $type]) {
            $p->stages()->create(['name' => $n, 'color' => $c, 'probability' => $prob, 'type' => $type, 'sort' => $i]);
        }

        return $p;
    }

    /** @return list<string> */
    public static function tagNames(MarketingLead $lead): array
    {
        $type = Str::headline(str_replace('_', ' ', $lead->business_type));

        return array_values(array_filter([
            $lead->form === 'partner' ? 'Partner lead' : 'Demo request',
            Str::limit($type, 40, ''),
            $lead->ad_name ? Str::limit('Ad: '.$lead->ad_name, 50, '') : ($lead->utm_source ? Str::limit('Source: '.$lead->utm_source, 50, '') : 'Source: website'),
        ]));
    }

    public static function summary(MarketingLead $lead): string
    {
        $rows = [
            'Form' => $lead->form === 'partner' ? 'Partner / agency' : 'Demo request',
            'Business' => $lead->business_name, 'Business type' => $lead->business_type, 'Team size' => $lead->team_size,
            'Customers per month' => $lead->monthly_customers, 'City' => $lead->city,
            'Interests' => implode(', ', (array) $lead->interests), 'Message' => $lead->message,
            'Website' => $lead->website, 'Clients' => $lead->clients_count, 'Services' => implode(', ', (array) $lead->services),
            'Ad' => $lead->ad_name, 'UTM' => implode(' / ', array_filter([$lead->utm_source, $lead->utm_medium, $lead->utm_campaign, $lead->utm_content, $lead->utm_term])),
            'Page' => $lead->page_url,
        ];

        return "Marketing site lead #{$lead->id}\n".collect($rows)->filter(fn ($v) => $v !== null && $v !== '')->map(fn ($v, $k) => "{$k}: {$v}")->implode("\n");
    }
}
