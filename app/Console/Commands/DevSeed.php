<?php

namespace App\Console\Commands;

use App\Models\Announcement;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Contact;
use App\Models\ContactNote;
use App\Models\ContactTask;
use App\Models\CustomField;
use App\Models\LifecycleStage;
use App\Models\Media;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\Plan;
use App\Models\Reseller;
use App\Models\Segment;
use App\Models\Tag;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Support\Audit;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * DEV ONLY: realistic sample data for screenshots and manual testing in /home/msgsaas/dev.
 * Refuses to run outside APP_ENV=local. Logins go to the secrets file, never the console.
 */
class DevSeed extends Command
{
    protected $signature = 'msgsaas:dev-seed {--secrets= : Where to write the dev logins (default $HOME/.secrets-dev)}';

    protected $description = 'Seed sample data in the dev environment (refuses on production)';

    public function handle(): int
    {
        if (! app()->environment('local') || config('database.connections.'.config('database.default').'.database') === 'msgsaas') {
            $this->error('Refusing: dev-seed only runs with APP_ENV=local and never on the live database.');

            return self::FAILURE;
        }

        $file = $this->option('secrets') ?: rtrim((string) getenv('HOME'), '/').'/.secrets-dev';
        $logins = [];
        $make = function (string $email, string $name, array $attrs = []) use (&$logins): User {
            $user = User::where('email', $email)->first();

            if (! $user) {
                $password = Str::password(16, symbols: false);
                $user = User::create(['name' => $name, 'email' => $email, 'password' => $password]);
                $logins[$email] = $password;
            }

            $user->forceFill(['email_verified_at' => $user->email_verified_at ?? now(), ...$attrs])->save();

            return $user;
        };

        $admin = $make('admin@dev.msgsaas.test', 'Dev Admin', ['is_super_admin' => true]);

        $plans = collect([
            ['name' => 'Starter', 'price' => 499, 'max_numbers' => 1, 'max_messages_month' => 5000, 'features' => ['webhooks']],
            ['name' => 'Growth', 'price' => 1499, 'max_numbers' => 3, 'max_messages_month' => 50000, 'features' => ['api', 'webhooks', 'chatbot']],
            ['name' => 'Scale', 'price' => 14999, 'interval' => 'year', 'max_numbers' => 10, 'max_messages_month' => null, 'features' => ['api', 'webhooks', 'chatbot', 'flow_builder', 'ai', 'group_tools']],
        ])->map(fn ($p, $i) => Plan::firstOrCreate(['name' => $p['name']], ['interval' => 'month', 'sort' => $i, ...$p]));

        $resellerOwner = $make('reseller@dev.msgsaas.test', 'Priya Partner');
        $reseller = Reseller::firstOrCreate(['slug' => 'connectly'], ['owner_user_id' => $resellerOwner->id, 'name' => 'Connectly', 'max_workspaces' => 50]);
        $reseller->branding()->firstOrCreate([], ['app_name' => 'Connectly', 'primary_color' => '#6366f1']);
        $resellerOwner->forceFill(['reseller_id' => $reseller->id])->save();

        $people = ['Aarav Sharma', 'Diya Patel', 'Kabir Mehta', 'Ananya Iyer', 'Rohan Gupta', 'Ishita Rao', 'Vihaan Singh', 'Meera Nair', 'Arjun Reddy', 'Sara Khan', 'Dev Malhotra', 'Neha Joshi', 'Kunal Bose', 'Tara Menon', 'Yash Kulkarni', 'Pooja Das', 'Rahul Verma', 'Zoya Ali'];
        $shops = ['Sharma Traders', 'Patel Sweets', 'Mehta Electronics', 'Iyer Clinic', 'Gupta Fashion', 'Rao Realty', 'Singh Motors', 'Nair Ayurveda', 'Reddy Foods', 'Khan Travels', 'Malhotra Gym', 'Joshi Tutorials', 'Bose Books', 'Menon Bakery', 'Kulkarni Pharma', 'Das Decor', 'Verma Jewellers', 'Ali Opticals'];

        foreach ($people as $i => $name) {
            $email = Str::slug($name, '.').'@dev.msgsaas.test';
            $user = $make($email, $name, [
                'reseller_id' => $i % 6 === 0 ? $reseller->id : null,
                'email_verified_at' => $i % 5 === 0 ? null : now(),
                'suspended_at' => $i === 7 ? now() : null,
                'created_at' => now()->subDays(30 - $i * 1.5),
            ]);

            $ws = $user->ownedWorkspaces()->first() ?? tap(Workspace::createFor($user, $shops[$i], $user->reseller_id), fn ($w) => $user->switchWorkspace($w));
            $ws->forceFill(['plan_id' => $i % 4 === 3 ? null : $plans[$i % 3]->id, 'plan_expires_at' => now()->addDays(10 + $i * 7), 'status' => $i === 11 ? 'suspended' : 'active'])->save();

            if ($i < 12 && WaNumber::withoutGlobalScopes()->where('workspace_id', $ws->id)->doesntExist()) {
                $status = ['connected', 'connected', 'connected', 'disconnected', 'connecting', 'logged_out'][$i % 6];
                $number = WaNumber::withoutGlobalScopes()->create([
                    'workspace_id' => $ws->id, 'connect_method' => $i % 2 ? 'pairing_code' : 'qr', 'name' => $i % 2 ? 'Sales line' : 'Support',
                    'phone' => '91'.(9000000000 + $i * 7919311), 'status' => $status, 'last_error' => $status === 'disconnected' ? 'max_retries' : null,
                    'connected_at' => $status === 'connected' ? now()->subDays($i + 1) : null, 'last_seen_at' => now()->subMinutes($i * 37),
                ]);

                for ($d = 13; $d >= 0; $d--) {
                    $count = random_int(2, 12) + (13 - $d);

                    for ($k = 0; $k < $count; $k++) {
                        $at = now()->subDays($d)->setTime(random_int(9, 20), random_int(0, 59));
                        $out = $k % 3 !== 0;
                        Message::withoutGlobalScopes()->insert([
                            'workspace_id' => $ws->id, 'wa_number_id' => $number->id, 'direction' => $out ? 'out' : 'in', 'type' => 'text',
                            'body' => $out ? 'Thanks for your order!' : 'Is this available?', 'wa_message_id' => Str::uuid()->toString(),
                            'remote_phone' => '9198'.random_int(10000000, 99999999), 'status' => $out ? ['sent', 'delivered', 'read', 'read'][random_int(0, 3)] : 'received',
                            'source' => $out ? 'campaign' : 'incoming', 'created_at' => $at, 'updated_at' => $at,
                        ]);
                    }
                }
            }

            if ($i % 4 === 0) {
                $wallet = Wallet::for($ws);

                if ($wallet->transactions()->doesntExist()) {
                    $wallet->post('credit', 500 + $i * 100, 'Welcome credit', $admin, 'seed');
                }
            }
        }

        $this->seedContacts(Workspace::where('name', 'Patel Sweets')->first());
        $this->seedOperations($admin, $reseller);

        Announcement::firstOrCreate(['title' => 'New: pairing-code linking'], ['body' => 'You can now link WhatsApp numbers with an 8-character code, no QR scan needed.', 'level' => 'success', 'created_by' => $admin->id]);
        Audit::log('system.dev_seeded', null, ['users' => count($people)], actor: null);

        if ($logins !== []) {
            $old = umask(0077);
            file_put_contents($file, "\n# DEV logins (msgsaas_dev only), ".now()->toDateTimeString()."\n".collect($logins)->map(fn ($p, $e) => "{$e}={$p}")->implode("\n")."\n", FILE_APPEND);
            umask($old);
            chmod($file, 0600);
        }

        $this->info('Dev data ready. Logins (new ones only) in '.$file);

        return self::SUCCESS;
    }

    /** CRM demo data for one workspace: stages, tags, fields, 60 contacts with notes, tasks and messages. */
    /** Billing history (12 months), payments to review, tickets, changelog, login history: for the admin screens. */
    private function seedOperations(User $admin, Reseller $reseller): void
    {
        if (\App\Models\Payment::withoutGlobalScopes()->where('reference', 'like', 'SEED-%')->exists()) {
            return;
        }
        config(['mail.default' => 'array']); // no emails from seeding
        $reseller->forceFill(['commission_rate' => 10])->save();
        $workspaces = Workspace::whereNotNull('plan_id')->with('plan')->orderBy('id')->limit(12)->get();
        $methods = ['upi', 'upi', 'bank', 'razorpay', 'manual'];
        foreach ($workspaces as $i => $ws) {
            $expires = $ws->plan_expires_at;
            $months = $ws->plan->interval === 'year' ? [11] : range(min(11, 3 + $i), 0);
            foreach ($months as $m) {
                $quote = \App\Support\Billing\Pricing::quote($ws, ['purpose' => 'plan', 'plan_id' => $ws->plan_id, 'interval' => $ws->plan->interval]);
                $p = \App\Support\Billing\Billing::create($ws, $ws->owner, $quote, $methods[($i + $m) % 5], ['reference' => 'SEED-'.$ws->id.'-'.$m]);
                \App\Support\Billing\Billing::approve($p, $admin);
                $at = now()->subMonths($m)->subDays(($i * 3) % 25);
                $p->forceFill(['created_at' => $at, 'reviewed_at' => $at])->saveQuietly();
                \App\Models\Invoice::withoutGlobalScopes()->where('payment_id', $p->id)->update(['issued_at' => $at, 'created_at' => $at]);
            }
            $ws->forceFill(['plan_expires_at' => $expires])->save();
        }
        \App\Models\ResellerLedgerEntry::where('reseller_id', $reseller->id)->update(['created_at' => now()->subDays(5)]);

        // Payments waiting for review, with a proof screenshot.
        foreach ($workspaces->take(3) as $k => $ws) {
            \Illuminate\Support\Facades\Storage::disk('local')->put("proofs/seed-{$ws->id}.png", (string) file_get_contents(public_path('brand/png/msgcrm-og-1200x630.png')));
            $quote = \App\Support\Billing\Pricing::quote($ws, ['purpose' => 'plan', 'plan_id' => $ws->plan_id, 'interval' => $ws->plan->interval]);
            \App\Support\Billing\Billing::create($ws, $ws->owner, $quote, $k === 1 ? 'bank' : 'upi', ['status' => 'review', 'reference' => $k === 2 ? 'SEED-'.$workspaces[0]->id.'-0' : 'SEED-UTR'.(4402100 + $k), 'proof_path' => "proofs/seed-{$ws->id}.png", 'notes' => $k === 0 ? 'Paid from HDFC account' : null]);
        }

        // Support tickets.
        $customers = $workspaces->take(4)->values();
        $mk = function (Workspace $ws, string $subject, string $cat, string $prio, string $body, int $hoursAgo) {
            $t = \App\Support\Helpdesk\Tickets::open($ws->owner, $ws, ['subject' => $subject, 'category' => $cat, 'priority' => $prio, 'body' => $body]);
            $t->forceFill(['created_at' => now()->subHours($hoursAgo), 'last_customer_reply_at' => now()->subHours($hoursAgo), 'sla_due_at' => now()->subHours($hoursAgo)->addHours(\App\Models\SupportTicket::SLA_HOURS[$prio])])->saveQuietly();

            return $t;
        };
        $t1 = $mk($customers[0], 'Campaign paused by itself', 'sending', 'high', "My Diwali campaign stopped at 40%. It says 'number cap reached'. Can you check?", 10);
        $mk($customers[1], 'Need GST invoice with company name', 'billing', 'normal', 'Please put "Patel Sweets Pvt Ltd" and our GSTIN on the last invoice.', 30);
        $mk($customers[2], 'QR code not scanning', 'numbers', 'urgent', 'The QR expires before WhatsApp opens the camera.', 1);
        \App\Support\Helpdesk\Tickets::staffReply($t1, $admin, "Your number hit its hourly cap. I raised it to 300/hour; resume the campaign from the campaign page.");
        $resellerCustomer = Workspace::where('reseller_id', $reseller->id)->with('owner')->first();
        if ($resellerCustomer) {
            $rt = $mk($resellerCustomer, 'Custom domain shows a certificate warning', 'technical', 'high', 'app.connectly.in shows "not secure".', 6);
            \App\Support\Helpdesk\Tickets::escalate($rt, $reseller->owner, 'SSL renewal failed on our side, please check.');
        }
        foreach ([['Need GST invoice', "Hi! Thanks for reaching out.\n\nYou can download every invoice from Billing → Payments & invoices. Let us know if anything is missing."], ['Reconnect a number', "Open Numbers, choose the number and click Reconnect. Keep the phone online for the first few minutes."]] as [$title, $body]) {
            \App\Models\CannedReply::firstOrCreate(['title' => $title, 'reseller_id' => null], ['body' => $body]);
        }

        // Changelog.
        foreach ([['Channels are here', 'Post updates to your WhatsApp Channel followers: now, scheduled or repeating.', 6], ['Template gallery', '71 ready-made templates in English, Hindi and Hinglish, plus 8 chatbot flows.', 3]] as [$title, $body, $days]) {
            Announcement::firstOrCreate(['title' => $title], ['body' => $body, 'level' => 'success', 'display' => 'none', 'show_banner' => false, 'in_changelog' => true, 'starts_at' => now()->subDays($days), 'created_by' => $admin->id]);
        }

        // Login history for the admin user page.
        foreach ([['Chrome on Windows', '49.36.12.8', true, 1], ['Safari on iPhone', '106.51.2.77', true, 26], ['Chrome on Windows', '49.36.12.8', false, 50]] as [$device, $ip, $ok, $h]) {
            \App\Models\LoginEvent::create(['user_id' => $customers[1]->owner_id, 'ip' => $ip, 'device' => $device, 'location' => 'Ahmedabad, IN', 'success' => $ok, 'created_at' => now()->subHours($h)]);
        }
    }

    private function seedContacts(?Workspace $ws): void
    {
        if (! $ws) {
            return;
        }

        app(CurrentWorkspace::class)->runAs($ws, function () use ($ws) {
            if (Contact::exists()) {
                return;
            }

            $stages = LifecycleStage::ordered();
            $tags = collect([['VIP', '#f59e0b'], ['Wholesale', '#6366f1'], ['Diwali 2026', '#f43f5e'], ['Repeat buyer', '#10b981'], ['Mumbai', '#0ea5e9']])
                ->map(fn ($t) => Tag::create(['name' => $t[0], 'color' => $t[1]]));
            CustomField::create(['key' => 'city', 'label' => 'City', 'type' => 'dropdown', 'options' => ['Ahmedabad', 'Mumbai', 'Pune', 'Surat'], 'sort' => 0]);
            CustomField::create(['key' => 'birthday', 'label' => 'Birthday', 'type' => 'date', 'sort' => 1]);
            CustomField::create(['key' => 'orders', 'label' => 'Orders', 'type' => 'number', 'sort' => 2]);
            $owner = $ws->owner;
            $number = WaNumber::first();
            $first = ['Asha', 'Bhavesh', 'Chirag', 'Deepa', 'Esha', 'Farhan', 'Gauri', 'Hitesh', 'Isha', 'Jay', 'Komal', 'Lalit', 'Mansi', 'Nikhil', 'Ojas', 'Priya', 'Qasim', 'Riya', 'Sagar', 'Tanvi'];
            $last = ['Shah', 'Desai', 'Joshi', 'Mehta', 'Patel'];

            for ($i = 0; $i < 60; $i++) {
                $name = $first[$i % 20].' '.$last[intdiv($i, 12) % 5];
                $c = Contact::create([
                    'phone' => '9198'.str_pad((string) (25000000 + $i * 7331), 8, '0', STR_PAD_LEFT),
                    'name' => $i % 13 === 5 ? null : $name,
                    'email' => $i % 3 === 0 ? Str::slug($name, '.').'@example.com' : null,
                    'company' => $i % 4 === 0 ? $last[$i % 5].' & Sons' : null,
                    'lifecycle_stage_id' => $i % 7 === 6 ? null : $stages[$i % 4]->id,
                    'owner_id' => $i % 2 ? $owner->id : null,
                    'custom_fields' => ['city' => ['Ahmedabad', 'Mumbai', 'Pune', 'Surat'][$i % 4], 'orders' => $i % 9],
                    'source' => ['import', 'whatsapp', 'manual'][$i % 3],
                    'opted_in_at' => $i % 3 === 0 ? now()->subDays(40) : null,
                    'opt_in_source' => $i % 3 === 0 ? 'import' : null,
                    'opted_out_at' => $i % 17 === 4 ? now()->subDays(3) : null,
                    'opt_out_source' => $i % 17 === 4 ? 'keyword:STOP' : null,
                    'on_whatsapp' => $i % 11 === 3 ? false : ($i % 5 === 0 ? null : true),
                    'last_message_at' => $i % 6 === 5 ? null : now()->subHours($i * 9),
                    'created_at' => now()->subDays(60 - $i),
                ]);
                $c->tags()->attach($tags->random(random_int(0, 2))->pluck('id'));

                if ($number && $i < 25) {
                    foreach (['Hi, is the kaju katli available?', 'Yes! 500 g box is ₹450. Shall I book one?', 'Please book 2 boxes for Saturday.'] as $k => $body) {
                        $at = now()->subHours($i * 9 + (3 - $k));
                        Message::create(['wa_number_id' => $number->id, 'contact_id' => $c->id, 'direction' => $k === 1 ? 'out' : 'in', 'type' => 'text', 'body' => $body, 'wa_message_id' => Str::uuid()->toString(), 'remote_phone' => $c->phone, 'status' => $k === 1 ? 'read' : 'received', 'source' => $k === 1 ? 'manual' : 'incoming', 'created_at' => $at, 'updated_at' => $at]);
                    }
                }
                if ($i % 5 === 0) {
                    ContactNote::create(['contact_id' => $c->id, 'user_id' => $owner->id, 'body' => 'Prefers delivery after 6 pm. Asked about Diwali hampers.']);
                    ContactTask::create(['contact_id' => $c->id, 'user_id' => $owner->id, 'created_by' => $owner->id, 'title' => 'Send Diwali hamper price list', 'due_at' => now()->addDays($i % 4 - 1)]);
                }
            }

            $img = imagecreatetruecolor(1080, 720);
            imagefilledrectangle($img, 0, 0, 1080, 720, imagecolorallocate($img, 16, 185, 129));
            imagefilledellipse($img, 760, 300, 520, 520, imagecolorallocate($img, 245, 158, 11));
            imagestring($img, 5, 80, 340, 'DIWALI HAMPERS - 20% OFF', imagecolorallocate($img, 255, 255, 255));
            ob_start();
            imagejpeg($img, null, 85);
            $path = 'media/'.$ws->id.'/seed-diwali.jpg';
            Storage::disk('local')->put($path, (string) ob_get_clean());
            $thumb = imagescale($img, 480, 320);
            ob_start();
            imagejpeg($thumb, null, 78);
            Storage::disk('local')->put('media/'.$ws->id.'/seed-diwali-thumb.jpg', (string) ob_get_clean());
            $media = Media::create(['disk' => 'local', 'path' => $path, 'thumb_path' => 'media/'.$ws->id.'/seed-diwali-thumb.jpg', 'original_name' => 'diwali-hampers.jpg', 'mime' => 'image/jpeg', 'kind' => 'image', 'size' => Storage::disk('local')->size($path), 'width' => 1080, 'height' => 720, 'user_id' => $owner->id]);
            MessageTemplate::create(['name' => 'Diwali hamper offer', 'type' => 'image', 'media_id' => $media->id, 'body' => "{Hi|Hello|Namaste} {{first_name|there}} 🪔\n\nOur *Diwali hampers* are here: 20% off till Sunday.\nReply YES to book yours!", 'created_by' => $owner->id]);
            MessageTemplate::create(['name' => 'Order confirmation', 'type' => 'text', 'body' => "Thanks {{first_name|there}}! Your order is confirmed ✅\nWe will deliver after 6 pm.", 'created_by' => $owner->id]);
            MessageTemplate::create(['name' => 'Sweet of the week poll', 'type' => 'poll', 'payload' => ['question' => 'Which sweet should we make for Diwali?', 'options' => ['Kaju katli', 'Motichoor laddoo', 'Rasgulla', 'Soan papdi'], 'selectable' => 1], 'created_by' => $owner->id]);
            MessageTemplate::create(['name' => 'Shop location', 'type' => 'location', 'payload' => ['lat' => 19.1197, 'lng' => 72.8468, 'name' => 'Patel Sweets, Andheri', 'address' => 'SV Road, Andheri West, Mumbai'], 'created_by' => $owner->id]);

            // A finished-looking demo campaign (rows only; nothing is sent in dev).
            $offer = MessageTemplate::where('name', 'Diwali hamper offer')->first();
            $confirm = MessageTemplate::where('name', 'Order confirmation')->first();
            $camp = Campaign::create(['name' => 'Diwali hampers 2026', 'kind' => 'bulk', 'status' => 'running', 'template_id' => $offer->id,
                'variants' => [['key' => 'A', 'template_id' => $offer->id, 'weight' => 50], ['key' => 'B', 'template_id' => $confirm->id, 'weight' => 50]],
                'number_ids' => $number ? [$number->id] : [], 'settings' => ['min_delay' => 12, 'max_delay' => 30, 'batch_size' => 50, 'batch_pause' => 5, 'window_start' => '09:00', 'window_end' => '20:00', 'timezone' => 'Asia/Kolkata'],
                'audience' => ['type' => 'all', 'all' => true], 'started_at' => now()->subHours(3), 'created_by' => $owner->id]);
            $statuses = ['read', 'read', 'replied', 'delivered', 'sent', 'read', 'failed', 'pending', 'pending', 'read'];
            foreach (Contact::orderBy('id')->get() as $i => $ct) {
                $st = $ct->opted_out_at ? 'skipped' : $statuses[$i % 10];
                $sentAt = in_array($st, ['pending', 'skipped', 'failed'], true) ? null : now()->subMinutes(180 - $i * 2);
                $delivered = in_array($st, ['delivered', 'read', 'replied'], true) ? $sentAt : null;
                $read = in_array($st, ['read', 'replied'], true) ? $sentAt : null;
                // Sent recipients get their message row, like real sends (counters are derived from these).
                $msg = $sentAt && $number ? Message::create(['wa_number_id' => $number->id, 'contact_id' => $ct->id, 'campaign_id' => $camp->id, 'direction' => 'out', 'type' => 'text',
                    'body' => 'Diwali hamper offer', 'wa_message_id' => 'DEV'.$camp->id.'-'.$i, 'remote_phone' => $ct->phone, 'status' => $read ? 'read' : ($delivered ? 'delivered' : 'sent'),
                    'source' => 'campaign', 'sent_at' => $sentAt, 'delivered_at' => $delivered, 'read_at' => $read, 'created_at' => $sentAt, 'updated_at' => $sentAt]) : null;
                CampaignRecipient::create(['campaign_id' => $camp->id, 'contact_id' => $ct->id, 'phone' => $ct->phone, 'variant' => $i % 2 ? 'B' : 'A', 'wa_number_id' => $sentAt ? $number?->id : null,
                    'status' => $st, 'error' => $st === 'skipped' ? 'opted_out' : ($st === 'failed' ? 'invalid_message' : null), 'sent_at' => $sentAt, 'message_id' => $msg?->id,
                    'delivered_at' => $delivered, 'read_at' => $read, 'replied_at' => $st === 'replied' ? $sentAt : null]);
            }
            $camp->forceFill(['total' => CampaignRecipient::where('campaign_id', $camp->id)->count(), 'last_tick_at' => now(), 'tick_token' => null])->save();
            $camp->recount();

            \App\Support\Crm\DemoCrm::seed($ws);
            Segment::create(['name' => 'Mumbai VIPs', 'type' => 'dynamic', 'filters' => ['tags' => [$tags[0]->id]]]);
            $list = Segment::create(['name' => 'Diwali hamper list', 'type' => 'static']);
            $list->contacts()->attach(Contact::limit(12)->pluck('id'));
        });
    }
}
