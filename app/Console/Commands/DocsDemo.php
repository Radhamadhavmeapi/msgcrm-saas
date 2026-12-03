<?php

namespace App\Console\Commands;

use App\Support\Settings\Settings;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Demo data for the help-centre screenshots (scripts/docs-screenshots.mjs) in the DEV demo workspace
 * "Patel Sweets". Fake names and numbers only. Everything it adds is inert: posts and schedules are
 * stored as already sent / paused, so nothing is ever queued for sending. Refuses to run outside a
 * local environment with a *_dev database.
 *
 *   php artisan msgsaas:docs-demo          # add what is missing (idempotent)
 *   php artisan msgsaas:docs-demo --ids    # print record ids for "{placeholder}" paths as JSON
 */
class DocsDemo extends Command
{
    protected $signature = 'msgsaas:docs-demo {--ids : Only print the ids used by the screenshot specs}';

    protected $description = 'DEV only: demo data + record ids for the help-centre screenshots';

    public function handle(): int
    {
        $db = (string) config('database.connections.'.config('database.default').'.database');
        if (app()->environment('production') || ! str_ends_with($db, '_dev')) {
            $this->error('Refusing to run: DEV only (local environment and a *_dev database).');

            return self::FAILURE;
        }
        $ws = DB::table('workspaces')->where('name', 'Patel Sweets')->value('id');
        if (! $ws) {
            $this->error('Demo workspace "Patel Sweets" not found (run the dev seed first).');

            return self::FAILURE;
        }
        if (! $this->option('ids')) {
            $this->seed((int) $ws);
        }
        $this->line(json_encode($this->ids((int) $ws)));

        return self::SUCCESS;
    }

    /** @return array<string, int|string|null> */
    private function ids(int $ws): array
    {
        $first = fn (string $table, array $where = [], string $order = 'id') => DB::table($table)->where('workspace_id', $ws)->where($where)->orderBy($order)->value('id');
        $contact = DB::table('contacts')->where('workspace_id', $ws)->whereNull('deleted_at')
            ->orderByRaw('(select count(*) from deals d where d.contact_id = contacts.id) desc')->orderBy('id')->value('id');

        return [
            'workspace' => $ws,
            'contact' => $contact,
            'deal' => $first('deals'),
            'number' => $first('wa_numbers'),
            'campaign' => $first('campaigns'),
            'flow' => $first('flows'),
            'template' => $first('message_templates'),
            'company' => $first('companies'),
            'conversation' => $first('conversations', [], 'id'),
            'segment' => $first('segments'),
            'pipeline' => $first('pipelines'),
            'group' => $first('wa_groups'),
            'channel' => $first('wa_channels'),
            'link' => $first('chat_links'),
            'form' => $first('chat_forms'),
            'widget' => $first('chat_widgets'),
            'integration' => $first('integrations'),
            'ticket' => DB::table('support_tickets')->where('workspace_id', $ws)->value('id'),
            'reseller_customer' => DB::table('workspaces')->whereNotNull('reseller_id')->value('id'),
            'import_pending' => DB::table('contact_imports')->where(['workspace_id' => $ws, 'status' => 'pending', 'original_name' => 'diwali-buyers.csv'])->value('id'),
            'import_done' => DB::table('contact_imports')->where(['workspace_id' => $ws, 'status' => 'done', 'original_name' => 'shop-customers.csv'])->value('id'),
            'opted_out_contact' => DB::table('contacts')->where('workspace_id', $ws)->whereNull('deleted_at')->where('opt_out_source', 'keyword:STOP')->orderBy('id')->value('id'),
            'consent_contact' => DB::table('contacts')->where('workspace_id', $ws)->whereNull('deleted_at')->whereNull('opted_in_at')->whereNull('opted_out_at')->orderBy('id')->value('id'),
        ];
    }

    private function seed(int $ws): void
    {
        $now = now();
        $number = (int) DB::table('wa_numbers')->where('workspace_id', $ws)->value('id');
        $owner = (int) DB::table('workspace_user')->where('workspace_id', $ws)->where('role', 'owner')->value('user_id');
        $tag = DB::table('tags')->where('workspace_id', $ws)->value('id');
        $add = function (string $table, array $match, array $values) use ($now) {
            if (! DB::table($table)->where($match)->exists()) {
                DB::table($table)->insert([...$match, 'created_at' => $now, 'updated_at' => $now, ...$values]);
                $this->info("+ {$table}");
            }
        };

        foreach ([['Patel Sweets – Wholesale buyers', 128, true], ['Ahmedabad Sweet Lovers', 342, true], ['Diwali Orders 2026', 57, false]] as $i => [$name, $size, $admin]) {
            $add('wa_groups', ['workspace_id' => $ws, 'jid' => "1203630000000000{$i}@g.us"], [
                'wa_number_id' => $number, 'subject' => $name, 'description' => 'Fresh sweets, offers and order updates.', 'size' => $size, 'is_admin' => $admin,
                'announce' => false, 'locked' => false, 'welcome_enabled' => $i === 0, 'welcome_text' => $i === 0 ? 'Welcome {{mention}} to Patel Sweets! 🍬' : null, 'synced_at' => $now,
            ]);
        }
        $add('wa_channels', ['workspace_id' => $ws, 'jid' => '120363000000000001@newsletter'], [
            'wa_number_id' => $number, 'name' => 'Patel Sweets Offers', 'description' => 'Daily fresh sweets and festival offers.', 'invite' => 'https://whatsapp.com/channel/0029VaDEMO000000000000',
            'followers' => 1240, 'role' => 'owner', 'verified' => false, 'synced_at' => $now,
        ]);
        $add('chat_links', ['workspace_id' => $ws, 'slug' => 'patel-diwali'], ['name' => 'Diwali order link', 'phone' => DB::table('wa_numbers')->where('id', $number)->value('phone'), 'message' => 'Hi! I want to order Diwali sweets 🪔', 'clicks' => 0, 'is_active' => true]);
        $add('chat_links', ['workspace_id' => $ws, 'slug' => 'patel-shop-qr'], ['name' => 'Shop counter QR', 'phone' => DB::table('wa_numbers')->where('id', $number)->value('phone'), 'message' => 'Hi Patel Sweets!', 'clicks' => 0, 'is_active' => true]);
        $phone = (string) DB::table('wa_numbers')->where('id', $number)->value('phone');
        $add('chat_links', ['workspace_id' => $ws, 'slug' => 'insta-bio'], ['name' => 'Instagram bio', 'phone' => $phone, 'message' => 'Hi! I want to order sweets.', 'clicks' => 0, 'is_active' => true]);
        $add('chat_forms', ['workspace_id' => $ws, 'slug' => 'diwali-enquiry'], [
            'name' => 'Diwali enquiry',
            'fields' => json_encode([['key' => 'name', 'label' => 'Your name', 'required' => true], ['key' => 'message', 'label' => 'What would you like to order?', 'required' => false]]),
            'settings' => json_encode(['title' => 'Diwali sweets enquiry', 'description' => 'Tell us what you need. We reply on WhatsApp.', 'button' => 'Chat on WhatsApp', 'phone' => $phone, 'message' => 'Hi, I am {{name}}. {{message}}', 'tag_id' => $tag, 'consent_text' => 'I agree to receive messages from Patel Sweets on WhatsApp.']),
            'submissions' => 19, 'is_active' => true,
        ]);
        $insta = DB::table('chat_links')->where(['workspace_id' => $ws, 'slug' => 'insta-bio'])->value('id');
        if (! DB::table('chat_widgets')->where('workspace_id', $ws)->exists()) {
            DB::table('chat_widgets')->insert(['workspace_id' => $ws, 'key' => Str::lower(Str::random(20)), 'name' => 'Website chat button', 'chat_link_id' => $insta,
                'settings' => json_encode(['color' => '#16bf8b', 'position' => 'right', 'greeting' => 'Hi! Need help with an order? 🍬', 'button_text' => 'Chat with us', 'agent_name' => 'Diya from Patel Sweets', 'show_mobile' => true, 'delay' => 3]),
                'created_at' => $now, 'updated_at' => $now]);
            $this->info('+ chat_widgets');
        }
        $linkIds = DB::table('chat_links')->where('workspace_id', $ws)->pluck('id');
        if (! DB::table('link_clicks')->whereIn('chat_link_id', $linkIds)->exists()) {
            $rows = [];
            foreach (range(1, 60) as $i) {
                $rows[] = ['chat_link_id' => $linkIds[$i % count($linkIds)], 'device' => ['mobile', 'mobile', 'mobile', 'desktop', 'tablet'][$i % 5], 'country' => ['IN', 'IN', 'IN', 'AE', 'US', null][$i % 6],
                    'referrer' => ['instagram.com', 'google.com', null, 'facebook.com', 'patelsweets.example'][$i % 5], 'source' => ['link', 'qr', 'widget', 'link'][$i % 4], 'created_at' => $now->copy()->subHours($i * 11)];
            }
            DB::table('link_clicks')->insert($rows);
            foreach ($linkIds as $id) {
                DB::table('chat_links')->where('id', $id)->update(['clicks' => DB::table('link_clicks')->where('chat_link_id', $id)->count()]);
            }
            $this->info('+ link_clicks');
        }
        if (! DB::table('api_keys')->where('workspace_id', $ws)->exists()) {
            DB::table('api_keys')->insert(['workspace_id' => $ws, 'name' => 'Website orders', 'prefix' => 'msk_demo', 'key_hash' => hash('sha256', Str::random(40)), 'scopes' => json_encode(['messages:send', 'contacts:read']), 'rate_limit' => 60, 'created_by' => $owner ?: null, 'created_at' => $now, 'updated_at' => $now]);
            $this->info('+ api_keys');
        }
        $add('webhook_endpoints', ['workspace_id' => $ws, 'url' => 'https://example.com/whatsapp-hook'], ['secret' => encrypt(Str::random(32)), 'events' => json_encode(['message.incoming', 'message.status']), 'is_active' => true, 'failures' => 0]);
        $add('knowledge_sources', ['workspace_id' => $ws, 'name' => 'Price list & FAQ'], ['type' => 'text', 'location' => null, 'status' => 'ready', 'chunks' => 6, 'characters' => 4200]);
        // Inert: paused schedule, already-sent status post.
        $add('scheduled_messages', ['workspace_id' => $ws, 'name' => 'Sunday special reminder'], [
            'wa_number_id' => $number, 'audience' => json_encode(['all' => true]), 'text' => 'Hi {{first_name|there}}! Sunday special: fresh jalebi from 8 am 🍯', 'recurrence' => 'weekly', 'time' => '09:00', 'weekday' => 0,
            'start_date' => $now->toDateString(), 'timezone' => 'Asia/Kolkata', 'status' => 'paused', 'runs' => 3, 'created_by' => $owner ?: null,
        ]);
        $add('status_posts', ['workspace_id' => $ws, 'text' => 'Fresh kaju katli today! Order on WhatsApp 🍬'], ['wa_number_id' => $number, 'type' => 'text', 'background' => '#16bf8b', 'status' => 'sent', 'scheduled_at' => $now->copy()->subDay(), 'sent_at' => $now->copy()->subDay(), 'created_by' => $owner ?: null]);

        $this->team($ws, $owner, $add);
        $this->liveChat($ws, $owner, $add);
        $shop = $this->numbers($ws, $number, $add);
        $this->groupsAndChannels($ws, $number, $owner, $add);
        $this->contacts($ws, $owner, $add);
        $this->automation($ws, $number, $owner, $add);
        $this->developer($ws, $number, $owner, $add);
        $this->billing($ws, $owner, $add);
        $this->reseller($add);
        $this->unverifiedLogin($add);
        $this->info("Second number id {$shop}.");
    }

    /** Team: an agent, a viewer and a pending (never emailed) invitation. */
    private function team(int $ws, int $owner, callable $add): void
    {
        foreach ([['rahul.verma@dev.msgsaas.test', 'Rohan Verma', 'agent'], ['neha.joshi@dev.msgsaas.test', 'Neha Joshi', 'viewer']] as [$email, $name, $role]) {
            $uid = DB::table('users')->where('email', $email)->value('id');
            if (! $uid) {
                $uid = DB::table('users')->insertGetId(['name' => $name, 'email' => $email, 'password' => Hash::make(Str::random(32)), 'email_verified_at' => now(), 'current_workspace_id' => $ws, 'created_at' => now(), 'updated_at' => now()]);
                $this->info('+ users');
            }
            $add('workspace_user', ['workspace_id' => $ws, 'user_id' => $uid], ['role' => $role, 'available' => true]);
        }
        // Demo owner sees the product tour + onboarding checklist again (the screenshot bot dismisses the tour itself when needed).
        if ($owner) {
            $ob = json_decode((string) DB::table('users')->where('id', $owner)->value('onboarding'), true) ?: [];
            DB::table('users')->where('id', $owner)->update(['onboarding' => json_encode([...$ob, 'tour_done' => false, 'checklist_hidden' => false])]);
        }
        $add('workspace_invitations', ['workspace_id' => $ws, 'email' => 'kiran.shah@example.com'], ['role' => 'agent', 'token_hash' => hash('sha256', Str::random(40)), 'invited_by' => $owner ?: null, 'expires_at' => now()->addDays(6)]);
        DB::table('workspace_invitations')->where(['workspace_id' => $ws, 'email' => 'kiran.shah@example.com'])->whereNull('accepted_at')->update(['expires_at' => now()->addDays(6)]);
    }

    /** Live Chat: labels, quick replies, a note, CSAT, and the first listed chat = an open chat with a CRM-rich contact. */
    private function liveChat(int $ws, int $owner, callable $add): void
    {
        $agent = (int) DB::table('workspace_user')->where(['workspace_id' => $ws, 'role' => 'agent'])->value('user_id');
        foreach ([['Order issue', '#ef4444'], ['Bulk order', '#f59e0b'], ['Wholesale', '#0ea5e9']] as [$name, $color]) {
            $add('chat_labels', ['workspace_id' => $ws, 'name' => $name], ['color' => $color]);
        }
        $add('quick_replies', ['workspace_id' => $ws, 'shortcut' => 'price'], ['title' => 'Price list', 'body' => "Today's prices 🍬\nKaju katli ₹1,100/kg\nMotichoor laddoo ₹640/kg\nSoan papdi ₹480/kg\nFree delivery in Pune above ₹1,500."]);
        $add('quick_replies', ['workspace_id' => $ws, 'shortcut' => 'address'], ['title' => 'Shop address', 'body' => 'Patel Sweets, Shop 4, MG Road, Pune 411001. Open 9 am to 9 pm, all days.']);

        // First open chat in the list: the contact of the first deal (has a deal, a task and a note).
        $contact = DB::table('deals')->where('workspace_id', $ws)->orderBy('id')->value('contact_id');
        $conv = $contact ? DB::table('conversations')->where(['workspace_id' => $ws, 'contact_id' => $contact])->orderBy('id')->first() : null;
        if ($conv) {
            $latest = DB::table('conversations')->where('workspace_id', $ws)->where('id', '!=', $conv->id)->max('last_message_at');
            $own = DB::table('messages')->where('wa_number_id', $conv->wa_number_id)->where('remote_phone', $conv->phone)->max('created_at');
            $at = collect([$own, $latest ? Carbon::parse($latest)->addMinute() : null, $conv->last_message_at])->filter()->map(fn ($t) => Carbon::parse($t))->max();
            DB::table('conversations')->where('id', $conv->id)->update(['status' => 'open', 'snoozed_until' => null, 'resolved_at' => null, 'last_message_at' => $at, 'assigned_to' => $agent ?: $owner, 'unread_count' => 1]);
            $add('conversation_notes', ['workspace_id' => $ws, 'conversation_id' => $conv->id], ['user_id' => $owner ?: null, 'body' => 'Wants 40 hamper boxes delivered to the Hinjewadi office by Friday. Confirm GST invoice details before dispatch.']);
            $add('contact_tasks', ['workspace_id' => $ws, 'contact_id' => $contact, 'title' => 'Send the hamper delivery update on WhatsApp'], ['user_id' => $owner ?: null, 'created_by' => $owner ?: null, 'due_at' => now()->addDay()->setTime(11, 0)]);
            $add('contact_notes', ['workspace_id' => $ws, 'contact_id' => $contact, 'body' => 'Prefers sugar-free options for 10 of the boxes.'], ['user_id' => $owner ?: null]);
            $this->label($ws, 'Bulk order', [$conv->id]);
        }
        $others = DB::table('conversations')->where(['workspace_id' => $ws, 'status' => 'open'])->when($conv, fn ($q) => $q->where('id', '!=', $conv->id))->orderByDesc('last_message_at')->limit(4)->pluck('id')->all();
        $this->label($ws, 'Order issue', array_slice($others, 0, 2));
        $this->label($ws, 'Bulk order', array_slice($others, 2, 1));
        $this->label($ws, 'Wholesale', array_slice($others, 3, 1));

        // CSAT on + ~10 ratings within the last 30 days, resolved by the owner / agent.
        $settings = json_decode((string) DB::table('workspaces')->where('id', $ws)->value('crm_settings'), true) ?: [];
        $settings['csat'] = [...($settings['csat'] ?? []), 'enabled' => true];
        DB::table('workspaces')->where('id', $ws)->update(['crm_settings' => json_encode($settings)]);
        $scores = [5, 4, 5, 3, 5, 4, 5, 2, 4, 5];
        foreach (DB::table('conversations')->where(['workspace_id' => $ws, 'status' => 'resolved'])->orderBy('id')->limit(10)->pluck('id') as $i => $id) {
            $at = now()->subDays(1 + $i * 2)->setTime(10 + $i % 6, 15);
            DB::table('conversations')->where('id', $id)->update(['resolved_by' => $i % 2 && $agent ? $agent : ($owner ?: null), 'resolved_at' => $at->copy()->subMinutes(20),
                'csat_requested_at' => $at->copy()->subMinutes(19), 'csat_score' => $scores[$i], 'csat_at' => $at, 'resolution_seconds' => 1800 + $i * 420, 'first_response_seconds' => 90 + $i * 35]);
        }
    }

    /** @param list<int> $conversationIds */
    private function label(int $ws, string $name, array $conversationIds): void
    {
        $label = DB::table('chat_labels')->where(['workspace_id' => $ws, 'name' => $name])->value('id');
        foreach ($conversationIds as $cid) {
            DB::table('chat_label_conversation')->insertOrIgnore(['chat_label_id' => $label, 'conversation_id' => $cid]);
        }
    }

    /** A second (DB-only) connected number, caps + a past disconnect on Sales line, and a PAUSED warm-up on day 3 of 14. */
    private function numbers(int $ws, int $number, callable $add): int
    {
        $add('wa_numbers', ['workspace_id' => $ws, 'name' => 'Shop counter'], ['connect_method' => 'qr', 'phone' => '919820412345', 'status' => 'connected', 'connected_at' => now()->subDays(9), 'first_linked_at' => now()->subDays(9), 'last_seen_at' => now()->subMinutes(3), 'health_score' => 92]);
        $shop = (int) DB::table('wa_numbers')->where(['workspace_id' => $ws, 'name' => 'Shop counter'])->value('id');
        DB::table('wa_numbers')->where('id', $number)->update(['hourly_cap' => 60, 'daily_cap' => 300]);
        if (! DB::table('wa_number_events')->where(['wa_number_id' => $number, 'type' => 'disconnected'])->exists()) {
            $at = now()->subDays(4)->setTime(14, 12);
            DB::table('wa_number_events')->insert([
                ['workspace_id' => $ws, 'wa_number_id' => $number, 'type' => 'disconnected', 'reason' => 'connection_lost', 'created_at' => $at],
                ['workspace_id' => $ws, 'wa_number_id' => $number, 'type' => 'connected', 'reason' => null, 'created_at' => $at->copy()->addMinutes(7)],
            ]);
            $this->info('+ wa_number_events');
        }
        // Paused (the runner only picks 'active'); started 2 days ago in IST so it reads "Day 3 of 14".
        $add('warmups', ['workspace_id' => $ws, 'number_ids' => json_encode([$number, $shop])], ['status' => 'paused', 'days' => 14, 'start_volume' => 6, 'max_volume' => 40, 'started_on' => now('Asia/Kolkata')->subDays(2)->toDateString(), 'sent_today' => 0, 'sent_total' => 26]);
        DB::table('warmups')->where(['workspace_id' => $ws, 'number_ids' => json_encode([$number, $shop])])->update(['status' => 'paused', 'next_at' => null,
            'started_on' => now('Asia/Kolkata')->subDays(2)->toDateString(), 'last_day' => now('Asia/Kolkata')->subDay()->toDateString()]);

        return $shop;
    }

    private function groupsAndChannels(int $ws, int $number, int $owner, callable $add): void
    {
        $group = DB::table('wa_groups')->where('workspace_id', $ws)->where('is_admin', true)->orderBy('id')->first();
        if ($group) {
            DB::table('wa_groups')->where('id', $group->id)->update(['subject' => 'Patel Sweets Lovers', 'size' => 40, 'welcome_enabled' => true,
                'welcome_text' => 'Welcome {{mention}} to Patel Sweets Lovers! 🍬 Daily fresh sweets and offers here.',
                'moderation' => json_encode(['enabled' => true, 'links' => true, 'spam' => true, 'allow_domains' => ['patelsweets.in'], 'spam_keywords' => ['loan', 'crypto', 'earn money', 'work from home'], 'max_warnings' => 2, 'warn_text' => 'Please no links or promotions in this group 🙏'])]);
        }
        $jids = DB::table('wa_groups')->where('workspace_id', $ws)->where('is_admin', true)->orderBy('id')->limit(2)->pluck('jid')->all();
        $add('group_posts', ['workspace_id' => $ws, 'name' => 'Diwali sweets offer'], ['wa_number_id' => $number, 'group_jids' => json_encode($jids), 'text' => 'Diwali boxes are here! 🪔 Order before 25 Oct for 10% off.',
            'repeat' => 'none', 'scheduled_at' => now()->subDays(3), 'status' => 'done', 'cursor' => count($jids), 'results' => json_encode(array_fill_keys($jids, 'sent')), 'runs' => 1, 'created_by' => $owner ?: null]);

        $channel = DB::table('wa_channels')->where('workspace_id', $ws)->orderBy('id')->value('id');
        if ($channel) {
            $history = [];
            foreach (range(29, 0) as $d) {
                $history[now()->subDays($d)->toDateString()] = 1240 - $d * 9 - ($d % 4) * 3;
            }
            DB::table('wa_channels')->where('id', $channel)->update(['role' => 'OWNER', 'followers' => 1240, 'followers_history' => json_encode($history)]);
            $add('channel_posts', ['workspace_id' => $ws, 'wa_channel_id' => $channel, 'text' => 'Fresh motichoor laddoo ready at 11 am today! 🟠'], ['type' => 'text', 'repeat' => 'none', 'scheduled_at' => now()->subDays(2), 'status' => 'sent', 'sent_at' => now()->subDays(2), 'wa_message_id' => 'DEMO'.Str::upper(Str::random(12)), 'runs' => 1, 'created_by' => $owner ?: null]);
            // Cancelled: the runner only picks 'scheduled'.
            $add('channel_posts', ['workspace_id' => $ws, 'wa_channel_id' => $channel, 'text' => 'Weekend special: kesar peda combo 🎉'], ['type' => 'text', 'repeat' => 'weekly', 'scheduled_at' => now()->addDays(3)->setTime(4, 30), 'status' => 'cancelled', 'created_by' => $owner ?: null]);
        }
        DB::table('status_posts')->where(['workspace_id' => $ws, 'status' => 'sent'])->where('audience', 0)->update(['audience' => 214]);
        // 'scheduled' is the only way to show a scheduled status: far future, and the DEV app has no scheduler (cron runs ~/app only).
        $add('status_posts', ['workspace_id' => $ws, 'text' => 'Diwali 2027 pre-orders open! 🪔'], ['wa_number_id' => $number, 'type' => 'text', 'background' => '#f59e0b', 'status' => 'scheduled', 'scheduled_at' => '2027-10-20 03:30:00', 'created_by' => $owner ?: null]);
    }

    private function contacts(int $ws, int $owner, callable $add): void
    {
        foreach ([
            ['919820011201', 'Priya Mehta', 'priya.mehta@example.com', 'Mehta Caterers'], ['919820011202', 'Priya Mehta', null, null],
            ['919820011203', 'Rakesh Kumar', 'rakesh.kumar@example.com', 'Kumar Events'], ['919820011204', 'R. Kumar', 'rakesh.kumar@example.com', null],
        ] as [$phone, $name, $email, $company]) {
            $add('contacts', ['workspace_id' => $ws, 'phone' => $phone], ['name' => $name, 'email' => $email, 'company' => $company, 'source' => 'manual', 'score' => 20, 'custom_fields' => json_encode(['city' => 'Pune'])]);
        }
        // Lead scores: a few Hot (>= 60); Warm (30-59) already exist. (crm:recalculate-scores is not scheduled on DEV.)
        $ids = DB::table('contacts')->where('workspace_id', $ws)->whereNull('deleted_at')->whereNull('opted_out_at')->orderBy('id')->limit(16)->pluck('id')->all();
        foreach ([0 => 72, 3 => 66, 10 => 61, 15 => 64] as $i => $score) {
            isset($ids[$i]) && DB::table('contacts')->where('id', $ids[$i])->update(['score' => $score]);
        }
        // Opt-outs via STOP (2-3).
        if (DB::table('contacts')->where('workspace_id', $ws)->where('opt_out_source', 'keyword:STOP')->count() < 2) {
            DB::table('contacts')->where('workspace_id', $ws)->whereNull('opted_out_at')->whereNull('opted_in_at')->orderByDesc('id')->limit(2)
                ->update(['opted_out_at' => now()->subDays(5), 'opt_out_source' => 'keyword:STOP']);
        }
        // Birthday (date custom field) on a few contacts.
        foreach (DB::table('contacts')->where('workspace_id', $ws)->whereNull('deleted_at')->orderBy('id')->limit(6)->get(['id', 'custom_fields']) as $i => $c) {
            $f = json_decode((string) $c->custom_fields, true) ?: [];
            if (empty($f['birthday'])) {
                $f['birthday'] = sprintf('%d-%02d-%02d', 1980 + $i * 3, 1 + $i * 2, 5 + $i * 4);
                DB::table('contacts')->where('id', $c->id)->update(['custom_fields' => json_encode($f)]);
            }
        }

        // Imports: a pending one with a readable CSV, and a finished one with an error file.
        $disk = Storage::disk('local');
        $pending = "imports/{$ws}/demo-pending.csv";
        $disk->exists($pending) || $disk->put($pending, "phone,name,email,company,tags,City\n919820055101,Sneha Kulkarni,sneha.k@example.com,Kulkarni Caterers,wholesale,Pune\n919820055102,Amit Deshpande,,Deshpande Stores,retail,Nashik\n919820055103,Farah Shaikh,farah.s@example.com,,\"diwali,vip\",Mumbai\n919820055104,Vikram Joshi,vikram.j@example.com,Joshi Events,wholesale,Pune\n919820055105,Lata Pawar,,,retail,Satara\n");
        $add('contact_imports', ['workspace_id' => $ws, 'original_name' => 'diwali-buyers.csv', 'status' => 'pending'], ['user_id' => $owner ?: null, 'file_path' => $pending, 'total' => 5]);
        $done = "imports/{$ws}/demo-done.csv";
        $errors = "imports/{$ws}/demo-done-errors.csv";
        $disk->exists($done) || $disk->put($done, "phone,name\n919820066001,Demo Customer\n");
        $disk->exists($errors) || $disk->put($errors, "row,phone,error\n14,98200,Invalid phone number\n37,,Phone is empty\n58,91982006,Invalid phone number\n96,919820abc12,Invalid phone number\n");
        $add('contact_imports', ['workspace_id' => $ws, 'original_name' => 'shop-customers.csv', 'status' => 'done'], ['user_id' => $owner ?: null, 'file_path' => $done,
            'mapping' => json_encode(['phone', 'name', 'email', 'company', 'tags', 'field:city']), 'options' => json_encode(['duplicates' => 'update', 'tag_ids' => [], 'opt_in' => false, 'region' => 'IN']),
            'total' => 120, 'processed' => 120, 'created_count' => 104, 'updated_count' => 9, 'skipped_count' => 3, 'failed_count' => 4, 'error_file_path' => $errors,
            'started_at' => now()->subDays(2), 'finished_at' => now()->subDays(2)->addMinute()]);

        // Campaign 1: a few invalid_phone failures (opted-out skips already exist).
        $campaign = DB::table('campaigns')->where('workspace_id', $ws)->orderBy('id')->value('id');
        if ($campaign && DB::table('campaign_recipients')->where(['campaign_id' => $campaign, 'error' => 'invalid_phone'])->count() < 3) {
            DB::table('campaign_recipients')->where(['campaign_id' => $campaign, 'status' => 'failed'])->where('error', '!=', 'invalid_phone')->orderBy('id')->limit(3)->update(['error' => 'invalid_phone']);
        }
    }

    private function automation(int $ws, int $number, int $owner, callable $add): void
    {
        if (! DB::table('number_automations')->where('wa_number_id', $number)->exists()) {
            DB::table('number_automations')->insert(['workspace_id' => $ws, 'wa_number_id' => $number, 'created_at' => now(), 'updated_at' => now(), 'settings' => json_encode([
                'welcome_enabled' => true, 'welcome_text' => 'Hi {{first_name|there}}! 👋 Welcome to Patel Sweets. Type *price* for today\'s price list.',
                'away_enabled' => true, 'away_text' => 'Thanks for your message! 🙏 Our shop is closed now. We open at 9 am and will reply first thing.', 'away_cooldown' => 120, 'timezone' => 'Asia/Kolkata',
                'hours' => ['mon' => ['09:00', '21:00'], 'tue' => ['09:00', '21:00'], 'wed' => ['09:00', '21:00'], 'thu' => ['09:00', '21:00'], 'fri' => ['09:00', '21:00'], 'sat' => ['09:00', '22:00'], 'sun' => ['10:00', '20:00']],
                'missed_call_enabled' => true, 'missed_call_reject' => false, 'missed_call_text' => 'Sorry we missed your call! 📞 Send us your order here on WhatsApp.',
                'ai_enabled' => false,
            ])]);
            $this->info('+ number_automations');
        }
        // Keyword rule matching "rate" already exists in the dev seed (Price questions); add if missing.
        if (! DB::table('keyword_rules')->where('workspace_id', $ws)->where('keywords', 'like', '%"rate"%')->exists()) {
            $add('keyword_rules', ['workspace_id' => $ws, 'name' => 'Price questions'], ['match_type' => 'contains', 'keywords' => json_encode(['price', 'rate', 'kitna']), 'reply_type' => 'text', 'reply_text' => "Today's prices 🍬 Kaju katli ₹1,100/kg, Motichoor laddoo ₹640/kg.", 'is_active' => true]);
        }
        if (! DB::table('custom_fields')->where(['workspace_id' => $ws, 'key' => 'birthday'])->exists()) {
            $add('custom_fields', ['workspace_id' => $ws, 'key' => 'birthday'], ['label' => 'Birthday', 'type' => 'date', 'sort' => 1]);
        }
        $add('date_greetings', ['workspace_id' => $ws, 'name' => 'Birthday wishes'], ['field_key' => 'birthday', 'wa_number_id' => $number, 'text' => 'Happy birthday {{first_name|there}}! 🎂 Enjoy 15% off any sweet box this week at Patel Sweets.', 'time' => '10:00', 'is_active' => false]);
        $segment = DB::table('segments')->where('workspace_id', $ws)->orderBy('id')->value('id');
        $add('scheduled_messages', ['workspace_id' => $ws, 'name' => 'Monday offers'], ['wa_number_id' => $number, 'audience' => json_encode($segment ? ['segment_id' => $segment] : ['all' => true]),
            'text' => 'Hi {{first_name|there}}! Monday offer: 2 kg mixed mithai box at ₹999 🍬', 'recurrence' => 'weekly', 'time' => '10:00', 'weekday' => 1,
            'start_date' => now()->toDateString(), 'timezone' => 'Asia/Kolkata', 'status' => 'paused', 'runs' => 2, 'created_by' => $owner ?: null]);
        $add('knowledge_sources', ['workspace_id' => $ws, 'name' => 'Delivery & returns'], ['type' => 'text', 'status' => 'ready', 'chunks' => 3, 'characters' => 640]);
        $ks = DB::table('knowledge_sources')->where(['workspace_id' => $ws, 'name' => 'Delivery & returns'])->value('id');
        if (! DB::table('knowledge_chunks')->where('knowledge_source_id', $ks)->exists()) {
            foreach (['We deliver across Pune within 4 hours for orders placed before 6 pm. Free delivery above ₹1,500, else ₹60.', 'Outside Pune we courier dry sweets (soan papdi, kaju katli) in 2-4 days. Milk sweets are pickup or Pune delivery only.', 'Returns: if a box arrives damaged, send a photo on WhatsApp within 24 hours and we replace it free. Sweets cannot be returned once opened.'] as $text) {
                DB::table('knowledge_chunks')->insert(['workspace_id' => $ws, 'knowledge_source_id' => $ks, 'content' => $text, 'created_at' => now(), 'updated_at' => now()]);
            }
            $this->info('+ knowledge_chunks');
        }
    }

    private function developer(int $ws, int $number, int $owner, callable $add): void
    {
        $add('api_keys', ['workspace_id' => $ws, 'name' => 'Shop POS'], ['prefix' => 'msk_pos1', 'key_hash' => hash('sha256', Str::random(40)), 'scopes' => json_encode(['messages:send', 'contacts:read', 'contacts:write']),
            'rate_limit' => 120, 'last_used_at' => now()->subMinutes(14), 'last_ip' => '203.0.113.24', 'created_by' => $owner ?: null]);
        $keys = DB::table('api_keys')->where('workspace_id', $ws)->orderBy('id')->pluck('id')->all();
        if (! DB::table('api_request_logs')->where('workspace_id', $ws)->exists() && count($keys) >= 2) {
            $rows = [
                [1, 'POST', '/api/v1/messages', 201, 184, null, 'api'], [1, 'GET', '/api/v1/contacts', 200, 62, null, 'api'], [0, 'POST', '/api/v1/messages', 201, 201, null, 'api'],
                [0, 'POST', '/api/v1/contacts', 403, 12, 'insufficient_scope', 'api'], [1, 'POST', '/api/v1/messages', 422, 35, 'opted_out', 'api'], [1, 'GET', '/api/v1/numbers', 200, 41, null, 'playground'],
                [0, 'GET', '/api/v1/contacts?page=2', 200, 58, null, 'api'], [1, 'POST', '/api/v1/messages', 422, 19, 'validation_failed', 'playground'],
            ];
            foreach ($rows as $i => [$k, $method, $path, $status, $ms, $error, $source]) {
                DB::table('api_request_logs')->insert(['workspace_id' => $ws, 'api_key_id' => $keys[$k], 'method' => $method, 'path' => $path, 'status' => $status, 'duration_ms' => $ms,
                    'error_code' => $error, 'ip' => '203.0.113.24', 'source' => $source, 'created_at' => now()->subMinutes(15 + $i * 47)]);
            }
            $this->info('+ api_request_logs');
        }
        $endpoint = DB::table('webhook_endpoints')->where('workspace_id', $ws)->orderBy('id')->value('id');
        if ($endpoint && ! DB::table('webhook_deliveries')->where('webhook_endpoint_id', $endpoint)->exists()) {
            foreach ([
                ['ping', 'success', 1, 200, '{"ok":true}', 180], ['message.incoming', 'success', 1, 200, '{"received":true}', 95],
                ['message.status', 'failed', 3, 500, '{"error":"Internal Server Error"}', 30],
            ] as [$event, $status, $attempts, $code, $body, $mins]) {
                $at = now()->subMinutes($mins);
                DB::table('webhook_deliveries')->insert(['webhook_endpoint_id' => $endpoint, 'event' => $event, 'status' => $status, 'attempts' => $attempts, 'response_code' => $code, 'response_body' => $body,
                    'payload' => json_encode(['event' => $event, 'workspace_id' => $ws, 'data' => $event === 'ping' ? ['message' => 'Test event'] : ['number_id' => $number, 'from' => '919825000000', 'text' => 'Kaju katli 1 kg price?']]),
                    'next_attempt_at' => null, 'delivered_at' => $status === 'success' ? $at : null, 'created_at' => $at, 'updated_at' => $at]);
            }
            DB::table('webhook_endpoints')->where('id', $endpoint)->update(['last_success_at' => now()->subMinutes(95), 'last_failure_at' => now()->subMinutes(30)]);
            $this->info('+ webhook_deliveries');
        }
        $add('integrations', ['workspace_id' => $ws, 'type' => 'woocommerce', 'name' => 'patelsweets.in store'], ['token' => Str::random(40), 'secret' => Crypt::encryptString(Str::random(32)), 'wa_number_id' => $number,
            'settings' => json_encode(['rules' => ['order_created' => ['enabled' => true, 'template_id' => null, 'text' => 'Hi {{first_name|there}}! 🍬 Thanks for your order #{{order_id}}. We will message you when it ships.', 'delay_minutes' => 0]]]),
            'is_active' => true, 'events_count' => 2, 'last_event_at' => now()->subHours(3)]);
        $integration = DB::table('integrations')->where(['workspace_id' => $ws, 'type' => 'woocommerce'])->value('id');
        if (! DB::table('integration_events')->where('integration_id', $integration)->exists()) {
            DB::table('integration_events')->insert([
                ['integration_id' => $integration, 'event' => 'order_created', 'status' => 'ignored', 'summary' => 'No valid phone number', 'created_at' => now()->subHours(6)],
                ['integration_id' => $integration, 'event' => 'order_created', 'status' => 'processed', 'summary' => 'Message queued for +919820054210', 'created_at' => now()->subHours(3)],
            ]);
            $this->info('+ integration_events');
        }
        // DEV plan of the demo workspace: everything the docs show (API, webhooks, CRM, flows, AI, groups).
        $plan = DB::table('workspaces')->where('id', $ws)->value('plan_id');
        if ($plan) {
            $features = json_decode((string) DB::table('plans')->where('id', $plan)->value('features'), true) ?: [];
            $features = array_values(array_unique([...$features, 'api', 'webhooks', 'chatbot', 'crm_pipeline', 'flow_builder', 'ai', 'group_tools']));
            DB::table('plans')->where('id', $plan)->update(['features' => json_encode($features), 'max_numbers' => max(3, (int) DB::table('plans')->where('id', $plan)->value('max_numbers'))]);
        }
    }

    private function billing(int $ws, int $owner, callable $add): void
    {
        $plan = DB::table('workspaces')->where('id', $ws)->value('plan_id');
        $base = ['user_id' => $owner ?: null, 'purpose' => 'plan', 'plan_id' => $plan, 'interval' => 'month', 'subtotal' => 1499, 'tax' => 269.82, 'total' => 1768.82, 'currency' => 'INR', 'method' => 'upi'];
        $add('payments', ['workspace_id' => $ws, 'reference' => 'UTR 432198765012'], [...$base, 'status' => 'review', 'notes' => 'Paid from HDFC UPI', 'created_at' => now()->subHours(5)]);
        $add('payments', ['workspace_id' => $ws, 'reference' => 'UTR 431187654321'], [...$base, 'status' => 'rejected', 'reject_reason' => 'UTR not found in bank statement', 'reviewed_by' => 1, 'reviewed_at' => now()->subDays(8), 'created_at' => now()->subDays(9)]);
        $profile = json_decode((string) DB::table('workspaces')->where('id', $ws)->value('billing_profile'), true) ?: [];
        if (empty($profile['gstin'])) {
            DB::table('workspaces')->where('id', $ws)->update(['billing_profile' => json_encode(['legal_name' => 'Patel Sweets Pvt Ltd', 'gstin' => '27ABCDE1234F1Z5', 'state_code' => '27',
                'address' => 'Shop 4, MG Road, Pune, Maharashtra 411001', 'email' => 'accounts@patelsweets.in', 'phone' => '919820077001'])]);
        }
        $business = json_decode((string) DB::table('workspaces')->where('id', $ws)->value('business'), true) ?: [];
        if (empty($business['name'])) {
            DB::table('workspaces')->where('id', $ws)->update(['business' => json_encode(['name' => 'Patel Sweets', 'whatsapp' => '+919820077001', 'website' => 'https://patelsweets.in', 'support_email' => 'hello@patelsweets.in', 'address' => 'Shop 4, MG Road, Pune 411001', 'payment_link' => 'https://rzp.io/l/patelsweets'])]);
        }
        $wallet = DB::table('wallets')->where('workspace_id', $ws)->value('id');
        if (! $wallet) {
            $wallet = DB::table('wallets')->insertGetId(['workspace_id' => $ws, 'balance' => 0, 'currency' => 'INR', 'created_at' => now(), 'updated_at' => now()]);
        }
        if (! DB::table('wallet_transactions')->where('wallet_id', $wallet)->exists()) {
            $balance = 0;
            foreach ([['credit', 2000, 'Top-up via UPI', 20], ['debit', 350, 'Extra messages pack', 14], ['credit', 1000, 'Top-up via Razorpay', 6], ['debit', 120, 'AI replies usage', 2]] as [$type, $amount, $desc, $days]) {
                $balance += $type === 'credit' ? $amount : -$amount;
                DB::table('wallet_transactions')->insert(['wallet_id' => $wallet, 'type' => $type, 'amount' => $amount, 'balance_after' => $balance, 'description' => $desc, 'reference' => 'demo', 'created_by' => $owner ?: null, 'created_at' => now()->subDays($days), 'updated_at' => now()->subDays($days)]);
            }
            DB::table('wallets')->where('id', $wallet)->update(['balance' => $balance]);
            $this->info('+ wallet_transactions');
        }
        $add('coupons', ['reseller_id' => null, 'code' => 'DIWALI10'], ['type' => 'percent', 'value' => 10, 'plan_ids' => null, 'max_uses' => 500, 'used' => 12, 'valid_until' => now()->addMonths(2), 'is_active' => true]);
        // Platform payment methods (DEV settings table only; fake test keys).
        Settings::set([
            'payments.razorpay.enabled' => true, 'payments.razorpay.key_id' => 'rzp_test_DEMO000000000', 'payments.razorpay.key_secret' => 'demo_not_a_real_secret',
            'payments.upi.enabled' => true, 'payments.upi.vpa' => 'msgcrm.demo@okaxis', 'payments.upi.payee_name' => 'MsgCRM Demo',
            'payments.bank.enabled' => true, 'payments.bank.account_name' => 'MsgCRM Demo Pvt Ltd', 'payments.bank.account_number' => '50100123456789', 'payments.bank.ifsc' => 'HDFC0001234', 'payments.bank.bank_name' => 'HDFC Bank', 'payments.bank.branch' => 'Pune Camp',
        ]);

        // Exports of the demo owner: one ready (real file), one preparing (queued rows are never picked up later), one expired.
        $add('exports', ['user_id' => $owner, 'file_name' => 'deals-demo.csv'], ['workspace_id' => $ws, 'kind' => 'deals', 'format' => 'csv', 'status' => 'done', 'rows' => 3, 'finished_at' => now()]);
        $ready = DB::table('exports')->where(['user_id' => $owner, 'file_name' => 'deals-demo.csv'])->first();
        $path = "exports/{$ready->id}/deals-demo.csv";
        Storage::disk('local')->exists($path) || Storage::disk('local')->put($path, "\xEF\xBB\xBFTitle,Value,Stage,Contact\nDiwali hampers for staff,48000,New lead,Asha Shah\nCorporate gifting order,25000,Qualified,Bhavesh Shah\nWedding sweets order,62000,Proposal,Chirag Shah\n");
        DB::table('exports')->where('id', $ready->id)->update(['file_path' => $path, 'size' => Storage::disk('local')->size($path), 'expires_at' => now()->addDays(2)]);
        $add('exports', ['user_id' => $owner, 'file_name' => 'campaign-diwali-hampers.xlsx'], ['workspace_id' => $ws, 'kind' => 'campaign', 'format' => 'xlsx', 'status' => 'queued']);
        DB::table('exports')->where(['user_id' => $owner, 'file_name' => 'campaign-diwali-hampers.xlsx'])->update(['created_at' => now()->subMinutes(2)]);
        $add('exports', ['user_id' => $owner, 'file_name' => 'deals-october.csv'], ['workspace_id' => $ws, 'kind' => 'deals', 'format' => 'csv', 'status' => 'done', 'rows' => 41, 'size' => 5120,
            'file_path' => 'exports/expired/deals-october.csv', 'finished_at' => now()->subDays(9), 'expires_at' => now()->subDays(2)]);

        // Support ticket of the demo workspace: a staff reply (waiting for the customer).
        $ticket = DB::table('support_tickets')->where('workspace_id', $ws)->orderBy('id')->value('id');
        if ($ticket && ! DB::table('support_messages')->where(['support_ticket_id' => $ticket, 'side' => 'staff'])->exists()) {
            $staff = (int) DB::table('users')->where('is_super_admin', true)->value('id');
            DB::table('support_messages')->insert(['support_ticket_id' => $ticket, 'user_id' => $staff ?: null, 'side' => 'staff', 'internal' => false,
                'body' => 'Hi Diya, add your legal name and GSTIN under Billing > Billing details. All new invoices will show them. Should we reissue the last invoice too?', 'created_at' => now()->subHours(2), 'updated_at' => now()->subHours(2)]);
            DB::table('support_tickets')->where('id', $ticket)->update(['status' => 'pending', 'last_staff_reply_at' => now()->subHours(2), 'first_response_at' => now()->subHours(2)]);
            $this->info('+ support_messages');
        }
    }

    /** Reseller (reseller@dev.msgsaas.test): branding, domain, plans, customers, payment details and payments. */
    private function reseller(callable $add): void
    {
        $rid = DB::table('users')->where('email', 'reseller@dev.msgsaas.test')->value('reseller_id');
        if (! $rid) {
            return;
        }
        if (DB::table('reseller_brandings')->where('reseller_id', $rid)->exists()) {
            DB::table('reseller_brandings')->where('reseller_id', $rid)->update(['app_name' => 'Sharma Connect', 'primary_color' => '#e8590c', 'support_email' => 'help@sharmaconnect.in', 'support_phone' => '+919820088001']);
        } else {
            $add('reseller_brandings', ['reseller_id' => $rid], ['app_name' => 'Sharma Connect', 'primary_color' => '#e8590c', 'support_email' => 'help@sharmaconnect.in', 'support_phone' => '+919820088001']);
        }
        $add('reseller_domains', ['reseller_id' => $rid, 'domain' => 'app.sharmaconnect.in'], ['verification_token' => Str::lower(Str::random(32)), 'ssl_status' => 'pending']);
        foreach ([['Starter', 499, 1, 5000, 1000], ['Business', 999, 2, 20000, 5000], ['Pro', 1999, 5, 100000, 25000]] as $i => [$name, $price, $nums, $msgs, $contacts]) {
            $add('plans', ['reseller_id' => $rid, 'name' => $name], ['price' => $price, 'price_yearly' => $price * 10, 'currency' => 'INR', 'interval' => 'month', 'max_numbers' => $nums, 'max_messages_month' => $msgs,
                'max_contacts' => $contacts, 'max_agents' => $nums * 2, 'features' => json_encode($i ? ['api', 'webhooks', 'chatbot', 'crm_pipeline'] : ['chatbot']), 'is_public' => true, 'is_active' => true, 'sort' => $i]);
        }
        $plans = DB::table('plans')->where('reseller_id', $rid)->pluck('id', 'name');
        $customers = [];
        foreach ([['Kapoor Florists', 'kapoor.florists@dev.msgsaas.test', 'Nikhil Kapoor', 'Business', 40], ['Nair Tiffin Service', 'nair.tiffins@dev.msgsaas.test', 'Lakshmi Nair', 'Starter', 12]] as [$wsName, $email, $owner, $plan, $days]) {
            $uid = DB::table('users')->where('email', $email)->value('id')
                ?? DB::table('users')->insertGetId(['name' => $owner, 'email' => $email, 'password' => Hash::make(Str::random(32)), 'email_verified_at' => now(), 'reseller_id' => $rid, 'created_at' => now(), 'updated_at' => now()]);
            $add('workspaces', ['reseller_id' => $rid, 'name' => $wsName], ['owner_id' => $uid, 'plan_id' => $plans[$plan] ?? null, 'plan_expires_at' => now()->addDays($days)->endOfDay(), 'status' => 'active', 'timezone' => 'Asia/Kolkata']);
            $wid = DB::table('workspaces')->where(['reseller_id' => $rid, 'name' => $wsName])->value('id');
            $add('workspace_user', ['workspace_id' => $wid, 'user_id' => $uid], ['role' => 'owner', 'available' => true]);
            DB::table('users')->where('id', $uid)->whereNull('current_workspace_id')->update(['current_workspace_id' => $wid]);
            $customers[$wsName] = [$wid, $uid, $plans[$plan] ?? null, $plan === 'Business' ? 999 : 499];
        }
        $row = DB::table('resellers')->where('id', $rid)->first();
        $old = $row->payment_settings ? rescue(fn () => json_decode(Crypt::decryptString($row->payment_settings), true), [], false) : [];
        if (empty($old['upi']['enabled']) || empty($old['bank']['enabled'])) {
            DB::table('resellers')->where('id', $rid)->update(['payment_settings' => Crypt::encryptString(json_encode([
                'razorpay' => ['enabled' => false, 'key_id' => null, 'key_secret' => null, 'webhook_secret' => null],
                'upi' => ['enabled' => true, 'vpa' => 'sharmaconnect@okicici', 'payee' => 'Sharma Connect'],
                'bank' => ['enabled' => true, 'account_name' => 'Sharma Connect LLP', 'account_number' => '918020012345678', 'ifsc' => 'ICIC0000123', 'bank_name' => 'ICICI Bank', 'branch' => 'Andheri East'],
                'manual' => ['enabled' => false, 'instructions' => null],
            ]))]);
        }
        // Reseller-collected payments: some approved (revenue bars) and one UPI payment to review with an uploaded proof.
        foreach ($customers as $wsName => [$wid, $uid, $pid, $price]) {
            foreach ([1, 2, 3] as $m) {
                $add('payments', ['workspace_id' => $wid, 'reference' => 'UTR 4200'.$wid.'0'.$m], ['reseller_id' => $rid, 'collected_by_reseller' => true, 'user_id' => $uid, 'purpose' => 'plan', 'plan_id' => $pid, 'interval' => 'month',
                    'subtotal' => $price, 'tax' => round($price * 0.18, 2), 'total' => round($price * 1.18, 2), 'currency' => 'INR', 'method' => $m === 2 ? 'bank' : 'upi', 'status' => 'approved',
                    'reviewed_by' => DB::table('resellers')->where('id', $rid)->value('owner_user_id'), 'reviewed_at' => now()->subMonths($m), 'created_at' => now()->subMonths($m)->subHour()]);
            }
        }
        [$wid, $uid, $pid, $price] = $customers['Kapoor Florists'];
        $proof = "payment-proofs/{$wid}/demo-upi-proof.png";
        Storage::disk('local')->exists($proof) || Storage::disk('local')->put($proof, $this->proofImage());
        $add('payments', ['workspace_id' => $wid, 'reference' => 'UTR 435566778899'], ['reseller_id' => $rid, 'collected_by_reseller' => true, 'user_id' => $uid, 'purpose' => 'plan', 'plan_id' => $pid, 'interval' => 'month',
            'subtotal' => $price, 'tax' => round($price * 0.18, 2), 'total' => round($price * 1.18, 2), 'currency' => 'INR', 'method' => 'upi', 'status' => 'review', 'proof_path' => $proof, 'notes' => 'Paid via PhonePe', 'created_at' => now()->subHours(3)]);
    }

    /** A small PNG "UPI receipt" for the proof upload (GD if available, else a 1x1 PNG). */
    private function proofImage(): string
    {
        if (! function_exists('imagecreatetruecolor')) {
            return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        }
        $img = imagecreatetruecolor(360, 220);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        $green = imagecolorallocate($img, 22, 163, 74);
        $dark = imagecolorallocate($img, 30, 30, 30);
        imagefilledrectangle($img, 0, 0, 360, 44, $green);
        imagestring($img, 5, 16, 14, 'Payment successful', imagecolorallocate($img, 255, 255, 255));
        foreach (['Paid to: Sharma Connect', 'Amount: Rs 1,178.82', 'UTR: 435566778899', 'From: Kapoor Florists (demo)'] as $i => $line) {
            imagestring($img, 4, 16, 64 + $i * 32, $line, $dark);
        }
        ob_start();
        imagepng($img);

        return (string) ob_get_clean();
    }

    /** Unverified login for the verify-email shot; the password goes only to ~/.secrets-dev (never printed). */
    private function unverifiedLogin(callable $add): void
    {
        $email = 'new.owner@dev.msgsaas.test';
        $file = '/home/msgsaas/.secrets-dev';
        $known = is_readable($file) && preg_match('/^'.preg_quote($email, '/').'=/m', (string) file_get_contents($file));
        $uid = DB::table('users')->where('email', $email)->value('id');
        if (! $uid || ! $known) {
            $password = Str::password(16, symbols: false);
            if ($uid) {
                DB::table('users')->where('id', $uid)->update(['password' => Hash::make($password)]);
            } else {
                $uid = DB::table('users')->insertGetId(['name' => 'Tara Menon (new)', 'email' => $email, 'password' => Hash::make($password), 'created_at' => now(), 'updated_at' => now()]);
                $this->info('+ users (unverified)');
            }
            if (! $known) {
                $text = is_readable($file) ? (string) file_get_contents($file) : '';
                file_put_contents($file, ($text !== '' && ! str_ends_with($text, "\n") ? "\n" : '')."{$email}={$password}\n", FILE_APPEND);
                @chmod($file, 0600);
                $this->info('+ login saved to ~/.secrets-dev');
            }
        }
        DB::table('users')->where('id', $uid)->update(['email_verified_at' => null]);
        $add('workspaces', ['owner_id' => $uid, 'name' => 'Menon Bakery Demo'], ['status' => 'active', 'timezone' => 'Asia/Kolkata']);
        $wid = DB::table('workspaces')->where(['owner_id' => $uid, 'name' => 'Menon Bakery Demo'])->value('id');
        $add('workspace_user', ['workspace_id' => $wid, 'user_id' => $uid], ['role' => 'owner', 'available' => true]);
        DB::table('users')->where('id', $uid)->update(['current_workspace_id' => $wid]);
    }
}
