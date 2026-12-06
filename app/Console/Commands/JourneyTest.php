<?php

namespace App\Console\Commands;

use App\Actions\Fortify\CreateNewUser;
use App\Models\FollowupPerson;
use App\Models\User;
use App\Models\Workspace;
use App\Support\AdminAlerts\PlatformEvents;
use App\Support\Followups\Journey;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Live check of the customer journey for ONE test sign-up (the owner's own details): creates the account the way the
 * sign-up form does (new-sign-up admin alert + J1), marks it as a test journey (every later step one minute after the
 * previous one, dates ignored, J3 and J5 by e-mail only, so at most 8 WhatsApp), and with --cleanup deletes it again.
 * Nobody else is affected: test mode is a flag on this one person.
 */
class JourneyTest extends Command
{
    protected $signature = 'msgsaas:journey-test {email} {--phone=} {--name=Journey Test} {--cleanup : delete the test user, its workspace and journey log} {--status : show what was sent}';

    protected $description = 'Run the customer journey once, compressed, for one test sign-up (or delete it with --cleanup)';

    public function handle(): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $user = User::withTrashed()->where('email', $email)->first();

        if ($this->option('status')) {
            return $this->status($user);
        }
        if ($this->option('cleanup')) {
            return $this->cleanup($user);
        }
        if ($user) {
            $this->error('A user with that e-mail already exists. Use a fresh address (e.g. name+journey@gmail.com) or --cleanup first.');

            return self::FAILURE;
        }
        if (! Journey::since()) {
            $this->error('followups.journey_since is not set (run the migrations).');

            return self::FAILURE;
        }

        $password = Str::password(24);
        $user = app(CreateNewUser::class)->create([
            'name' => (string) $this->option('name'), 'email' => $email, 'phone' => (string) $this->option('phone'), 'whatsapp_optin' => '1',
            'password' => $password, 'password_confirmation' => $password,
        ]);
        $this->info('Created test user #'.$user->id.' ('.$email.')');

        rescue(fn () => PlatformEvents::signup($user)); // the real "New sign-up" admin alert
        Journey::onSignup($user->id);                     // J1 now (instant)
        $p = FollowupPerson::where('user_id', $user->id)->first();
        if (! $p) {
            $this->error('The test user is not a direct sign-up; nothing queued.');

            return self::FAILURE;
        }
        $p->forceFill(['journey_test' => true, 'journey_started_at' => now()])->save();
        $this->info('Test journey started for person #'.$p->id.': J1 now, then one step a minute (J2 … J10). Check with --status, delete with --cleanup.');

        return self::SUCCESS;
    }

    private function status(?User $user): int
    {
        $p = $user ? FollowupPerson::where('user_id', $user->id)->first() : null;
        if (! $p) {
            $this->warn('No test person.');

            return self::FAILURE;
        }
        $this->table(['Step', 'Channel', 'Status', 'Sent at', 'Note'], $p->messages()->whereNotNull('journey_step')->orderBy('id')->get()
            ->map(fn ($m) => [$m->journey_step, $m->channel, $m->status, $m->sent_at?->setTimezone('Asia/Kolkata')->format('H:i:s'), Str::limit((string) $m->error, 60)])->all());
        foreach ((array) $p->journey as $k => $v) {
            if (($v['result'] ?? '') === 'skipped') {
                $this->line("  {$k} skipped: ".($v['why'] ?? ''));
            }
        }

        return self::SUCCESS;
    }

    private function cleanup(?User $user): int
    {
        if (! $user) {
            $this->warn('No such user.');

            return self::SUCCESS;
        }
        if ($user->is_super_admin || ! FollowupPerson::where('user_id', $user->id)->where('journey_test', true)->exists()) {
            $this->error('Refused: only a test-journey user created by this command can be deleted here.');

            return self::FAILURE;
        }
        DB::transaction(function () use ($user) {
            FollowupPerson::where('user_id', $user->id)->delete(); // and its journey messages (cascade)
            foreach (Workspace::withoutGlobalScopes()->where('owner_id', $user->id)->get() as $ws) {
                $ws->delete();
            }
            $user->forceDelete();
        });
        $this->info('Deleted the test user, its workspace and journey log.');

        return self::SUCCESS;
    }
}
