<?php

namespace App\Console\Commands;

use App\Models\Contact;
use App\Models\ContactNote;
use App\Models\MarketingLead;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Console\Command;

/**
 * DEV ONLY: a contact with very long, unbroken text (name, note, lead with a huge UTM URL and long services) in the demo
 * customer's workspace, so tests/e2e/drawer.mjs can check the drawer never scrolls sideways. Idempotent. Prints the
 * contact id. Refuses outside APP_ENV=local and on the live database. Nothing is sent to anyone.
 */
class E2eFixtures extends Command
{
    protected $signature = 'msgsaas:e2e-fixtures {--email=diya.patel@ : Demo user (email prefix)}';

    protected $description = 'Dev only: long-text contact + lead for the drawer layout checks';

    public function handle(CurrentWorkspace $current): int
    {
        if (! app()->environment('local') || config('database.connections.'.config('database.default').'.database') === 'msgsaas') {
            $this->error('Refusing: e2e fixtures only run with APP_ENV=local and never on the live database.');

            return self::FAILURE;
        }
        $user = User::where('email', 'like', $this->option('email').'%')->first();
        $ws = $user ? Workspace::find($user->current_workspace_id) : null;
        if (! $ws) {
            $this->error('Demo user or workspace not found.');

            return self::FAILURE;
        }

        $id = $current->runAs($ws, function () use ($ws) {
            $phone = '919999900001'; // fictional, never messaged
            $long = 'Aaravvishwanathanmurugesansubramaniamkrishnamoorthy Venkataraghavanpadmanabhanchandrasekharan';
            $c = Contact::firstOrNew(['phone' => $phone]);
            $c->forceFill(['workspace_id' => $ws->id, 'name' => $long, 'company' => 'Klyqmatesinternationalbusinesssolutionsprivatelimitedandpartners', 'source' => 'website'])->save();
            $url = 'https://www.msgcrm.in/partners/start-your-software-business?utm_source=fb&utm_medium=paid_social&utm_campaign=Partner_%E2%80%93_Start_your_software_business_lookalike_2_percent_india_metro_tier1&utm_content=Partner_%E2%80%93_Start_your_software_business&fbclid='.str_repeat('IwZXh0bgNhZW0BMABhZGlkAasYH', 8);
            MarketingLead::updateOrCreate(['workspace_id' => $ws->id, 'contact_id' => $c->id], [
                'form' => 'partner', 'source' => 'website', 'status' => 'qualified', 'name' => $long, 'business_name' => $c->company,
                'email' => 'e2e.long@example.test', 'phone' => $phone, 'business_type' => 'digital_marketing_agency', 'city' => 'Thiruvananthapuram',
                'clients_count' => '50-100', 'services' => ['whatsapp_marketing_automation_and_chatbots', 'social_media_management_and_paid_advertising', 'website_design_development_and_search_engine_optimisation'],
                'utm_source' => 'fb', 'utm_medium' => 'paid_social', 'utm_campaign' => 'Partner_–_Start_your_software_business_lookalike_2_percent_india_metro_tier1',
                'utm_content' => 'Partner_–_Start_your_software_business', 'ad_name' => 'Partner – Start your software business', 'fbclid' => str_repeat('IwZXh0bgNhZW0BMABhZGlkAasYH', 8),
                'page_url' => $url, 'is_test' => true,
            ]);
            if (! ContactNote::where('contact_id', $c->id)->where('body', 'like', 'E2E long note%')->exists()) {
                ContactNote::forceCreate(['workspace_id' => $ws->id, 'contact_id' => $c->id, 'body' => 'E2E long note '.$url.' '.str_repeat('unbrokenstring', 30)]);
            }

            return $c->id;
        });
        $this->line((string) $id);

        return self::SUCCESS;
    }
}
