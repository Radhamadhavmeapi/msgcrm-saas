<?php

namespace App\Console\Commands;

use App\Models\MarketingLead;
use App\Support\Marketing\LeadCrm;
use App\Support\Settings\Settings;
use Illuminate\Console\Command;

/**
 * Put qualified marketing leads that arrived before Settings → marketing.workspace_id was set into that workspace's CRM,
 * exactly as LeadCrm::push does for new leads (contact matched by phone, tags, summary note, deal in the configured
 * pipeline). No messages and no admin alerts. Skips leads that already have a deal, test leads and "TEST…" names.
 *
 *   php artisan marketing:backfill-crm --dry-run
 */
class BackfillLeadCrm extends Command
{
    protected $signature = 'marketing:backfill-crm {--dry-run : List the leads, change nothing}';

    protected $description = 'Create the CRM contact + deal for qualified marketing leads received before the marketing workspace was set';

    public function handle(): int
    {
        if (! Settings::get('marketing.workspace_id')) {
            $this->error('Set the marketing-leads workspace first (Admin → Marketing leads settings).');

            return self::FAILURE;
        }

        $leads = MarketingLead::query()->where('status', 'qualified')->where('is_test', false)->whereNull('deal_id')->orderBy('id')->get()
            ->reject(fn (MarketingLead $l) => str_starts_with(mb_strtolower(trim((string) $l->name)), 'test') || str_starts_with(mb_strtolower(trim((string) $l->business_name)), 'test'));

        foreach ($leads as $lead) {
            $this->line("#{$lead->id} {$lead->form} · {$lead->business_name}");
            if (! $this->option('dry-run')) {
                LeadCrm::push($lead);
                $lead->refresh();
                $this->line("   → workspace {$lead->workspace_id}, contact {$lead->contact_id}, deal {$lead->deal_id}");
            }
        }
        $this->info(($this->option('dry-run') ? 'Dry run: ' : '').$leads->count().' lead(s).');

        return self::SUCCESS;
    }
}
