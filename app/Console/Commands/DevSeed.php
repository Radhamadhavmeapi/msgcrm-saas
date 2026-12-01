<?php

namespace App\Console\Commands;

use App\Models\Announcement;
use App\Models\Message;
use App\Models\Plan;
use App\Models\Reseller;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Support\Audit;
use Illuminate\Console\Command;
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
}
