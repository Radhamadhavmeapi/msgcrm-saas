<?php

namespace App\Console\Commands;

use App\Models\Reseller;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Seed 1 super admin, 1 demo reseller (with branding) and 1 demo customer workspace.
 * Passwords are random and written only to the secrets file (chmod 600), never printed.
 * Safe to run again: existing accounts are kept unless --reset is given.
 */
class DemoAccounts extends Command
{
    protected $signature = 'msgsaas:demo-accounts
        {--secrets= : File the logins are written to (default: $HOME/.secrets)}
        {--reset : Give the existing demo accounts new passwords}
        {--only= : Comma list limiting --reset to: super_admin, reseller, demo_workspace}';

    protected $description = 'Create the super admin and demo reseller/workspace logins';

    public const ADMIN_EMAIL = 'superadmin@msgcrm.in';

    public const RESELLER_EMAIL = 'reseller@demo.msgcrm.in';

    public const CUSTOMER_EMAIL = 'demo@demo.msgcrm.in';

    public function handle(): int
    {
        $file = $this->option('secrets') ?: rtrim((string) getenv('HOME'), '/').'/.secrets';
        $roles = ['super_admin', 'reseller', 'demo_workspace'];
        $only = $this->option('only') ? array_map('trim', explode(',', (string) $this->option('only'))) : $roles;

        if (array_diff($only, $roles) !== []) {
            $this->error('--only accepts: '.implode(', ', $roles));

            return self::FAILURE;
        }

        // Which accounts get new passwords (only meaningful with --reset).
        $resetFor = fn (string $role) => $this->option('reset') && in_array($role, $only, true);
        $reset = (bool) $this->option('reset');
        $logins = [];

        DB::transaction(function () use (&$logins, $reset, $resetFor) {
            // Super admin (no workspace: lands on /admin).
            [$admin, $logins['super_admin']] = $this->account(self::ADMIN_EMAIL, 'Super Admin', $resetFor('super_admin'));
            $admin->forceFill(['is_super_admin' => true])->save();

            // Demo reseller with its own brand.
            [$resellerOwner, $logins['reseller']] = $this->account(self::RESELLER_EMAIL, 'Demo Reseller Owner', $resetFor('reseller'));
            $reseller = Reseller::firstOrCreate(['slug' => 'demo'], [
                'owner_user_id' => $resellerOwner->id,
                'name' => 'Demo Reseller',
                'max_workspaces' => 25,
                'max_numbers' => 50,
                'monthly_message_pool' => 100000,
            ]);
            $reseller->branding()->firstOrCreate([], [
                'app_name' => 'Demo Connect',
                'primary_color' => '#4f46e5',
                'support_email' => 'support@demo.msgcrm.in',
                'footer_text' => 'Demo Connect is a demo reseller brand.',
            ]);
            $resellerOwner->forceFill(['reseller_id' => $reseller->id])->save();

            // Demo customer workspace under the demo reseller.
            [$customer, $logins['demo_workspace']] = $this->account(self::CUSTOMER_EMAIL, 'Demo Customer', $resetFor('demo_workspace'));
            $customer->forceFill(['reseller_id' => $reseller->id])->save();
            $workspace = $customer->ownedWorkspaces()->first()
                ?? Workspace::createFor($customer, 'Demo Workspace', $reseller->id);
            $customer->switchWorkspace($workspace);

            Audit::log('system.demo_accounts_seeded', null, ['reset' => $reset], actor: null);
        });

        $written = array_filter($logins);

        if ($written === []) {
            $this->info('Demo accounts already exist; passwords unchanged (use --reset for new ones).');

            return self::SUCCESS;
        }

        $this->writeSecrets($file, $written);
        $this->info('Demo accounts ready. Logins written to '.$file.' (chmod 600).');

        return self::SUCCESS;
    }

    /**
     * @return array{0: User, 1: array{email: string, password: string}|null}
     */
    private function account(string $email, string $name, bool $reset): array
    {
        $user = User::where('email', $email)->first();

        if ($user && ! $reset) {
            return [$user, null];
        }

        $password = Str::password(20, symbols: false);

        $user ??= new User(['name' => $name, 'email' => $email]);
        $user->password = $password;
        $user->email_verified_at ??= now();
        $user->save();

        return [$user, ['email' => $email, 'password' => $password]];
    }

    /**
     * @param  array<string, array{email: string, password: string}>  $logins
     */
    private function writeSecrets(string $file, array $logins): void
    {
        $url = config('app.url');
        $lines = ['', '# msgsaas demo logins, written '.now()->toDateTimeString().' UTC', "# Sign in at {$url}/login"];

        foreach ($logins as $role => $login) {
            $lines[] = sprintf('%s_email=%s', $role, $login['email']);
            $lines[] = sprintf('%s_password=%s', $role, $login['password']);
        }

        $old = umask(0077);
        file_put_contents($file, implode(PHP_EOL, $lines).PHP_EOL, FILE_APPEND | LOCK_EX);
        umask($old);
        chmod($file, 0600);
    }
}
