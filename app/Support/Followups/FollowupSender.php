<?php

namespace App\Support\Followups;

use App\Mail\FollowupMail;
use App\Mail\JourneyMail;
use App\Models\FollowupMessage;
use App\Models\Message;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Messaging\DirectSender;
use App\Support\Messaging\SendRefused;
use App\Support\Settings\Settings;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/**
 * Works through queued follow-ups (run every minute and right after a manual send):
 *  - WhatsApp: at most one per run, 60-90 s apart (random), the daily cap (default 30, manual + automatic), and
 *    for automatic / bulk sends only inside the sending window (10:00-19:00 IST). Sent through DirectSender on the
 *    follow-up number, so opt-outs, plan limits and the number's own caps still apply and the chat shows in Live Chat.
 *  - E-mail: up to 20 per run; automatic / bulk ones inside the window too.
 * Before sending it re-checks the person: done, snoozed, opted out, replied (automatic) or no longer in the stage,
 * and the template: an offer template is cancelled once the Current offer is off or expired (never an empty code).
 * Customer journey messages (journey_step set, see Journey) re-check their step's condition and are re-rendered just
 * before they go; their WhatsApp waits for 09:00–20:00 IST and the one-a-day rule, and their e-mail is the branded one.
 */
class FollowupSender
{
    public function __construct(private readonly DirectSender $direct, private readonly CurrentWorkspace $current) {}

    public static function sentToday(): int
    {
        $start = now()->setTimezone(Followups::tz())->startOfDay()->utc();

        return FollowupMessage::where('channel', 'whatsapp')->whereIn('status', ['sent', 'delivered', 'read'])->where('sent_at', '>=', $start)->count();
    }

    /** @return array{whatsapp: int, email: int, queued_auto: int} */
    public function run(): array
    {
        $lock = Cache::lock('followups:process', 110);
        if (! $lock->get()) {
            return ['whatsapp' => 0, 'email' => 0, 'queued_auto' => 0];
        }
        try {
            $auto = (bool) Settings::get('followups.automation') && Followups::inWindow() ? FollowupAutomation::run() : 0;
            $auto += rescue(fn () => Journey::run(), 0);

            return ['whatsapp' => $this->whatsapp(), 'email' => $this->emails(), 'queued_auto' => $auto];
        } finally {
            $lock->release();
        }
    }

    private function windowed(FollowupMessage $m): bool
    {
        return $m->rule_id !== null || $m->bulk;
    }

    /** A journey message: null when it may go (its body re-rendered with today's values), otherwise why it was skipped. */
    private function journeyBlocked(FollowupMessage $m): ?string
    {
        $p = $m->person;
        if (! $p) {
            return 'Person removed';
        }
        if ($m->channel === 'whatsapp' && ! Journey::whatsappAllowed($p, (string) $m->journey_step)) {
            return $p->journey_wa_off_at ? 'They replied STOP' : 'No WhatsApp consent';
        }
        if ($m->channel === 'email' && $p->email_unsub_at) {
            return 'Unsubscribed from e-mail';
        }
        if ($m->channel === 'whatsapp' && ! $p->journey_test && $m->created_at->lt(now()->subHours(36))) {
            return 'Skipped: waited more than 36 h for the sending window';
        }
        if ($why = Journey::skipReason((string) $m->journey_step, $p, $m->journey_key)) {
            return 'Skipped: '.$why;
        }
        try {
            $r = Journey::render((string) $m->journey_step, $p, $m->journey_key);
        } catch (\InvalidArgumentException $e) {
            return mb_substr('Skipped: '.$e->getMessage(), 0, 300);
        }
        $m->forceFill($m->channel === 'whatsapp' ? ['body' => $r['whatsapp']] : ['body' => $r['email'], 'subject' => mb_substr($r['subject'], 0, 195)]);

        return null;
    }

    /** Null when it may go, otherwise why it was cancelled. */
    private function blocked(FollowupMessage $m): ?string
    {
        $p = $m->person;
        if (! $p) {
            return 'Person removed';
        }
        // A signed-up person who turned this channel off (Settings → Notifications → Trial & plan reminders) gets nothing on it.
        if ($p->user_id && ($u = User::find($p->user_id)) && ! $u->wantsNotification('plan_expiry', $m->channel === 'whatsapp' ? 'whatsapp' : 'email')) {
            return 'Turned off in their notification settings';
        }
        if ($m->journey_step) {
            return $this->journeyBlocked($m);
        }
        if ($p->done_at) {
            return 'Marked done';
        }
        if ($m->channel === 'whatsapp' && $p->optin === 'out') {
            return 'Opted out';
        }
        $tpl = $m->template ? (Stages::templates()[$m->template] ?? null) : null;
        if ($tpl && $tpl['blocked']) {
            return mb_substr('Offer not available: '.$tpl['blocked'], 0, 300);
        }
        if ($this->windowed($m)) {
            if ($p->snoozed_until?->isFuture()) {
                return 'Snoozed';
            }
            if ($p->auto_stopped_at && $m->rule_id) {
                return 'Automation stopped ('.$p->auto_stop_reason.')';
            }
            if ($m->rule_id && ! in_array($m->stage, $p->stageKeys(), true)) {
                return 'No longer in this stage';
            }
            if ($m->rule_id && $tpl && ! Stages::conditionHolds($tpl, $p)) {
                return 'Template condition no longer holds';
            }
            if ($m->channel === 'whatsapp' && $p->optin !== 'in') {
                return 'Not opted in';
            }
        }

        return null;
    }

    private function whatsapp(): int
    {
        $rows = FollowupMessage::with('person')->where('channel', 'whatsapp')->where('status', 'queued')->orderByRaw('case when rule_id is null and bulk = 0 then 0 else 1 end')->orderBy('id')->limit(50)->get();
        foreach ($rows as $m) {
            if ($why = $this->blocked($m)) {
                $m->forceFill(['status' => 'cancelled', 'error' => $why])->save();

                continue;
            }
            if ($this->windowed($m) && ! Followups::inWindow()) {
                continue; // waits for the window
            }
            if ($m->journey_step && ! $m->person->journey_test && (! Journey::inWindow() || ! Journey::dayAllows($m->person, $m->journey_step))) {
                continue; // journey: 09:00-20:00 IST, one a day (instant steps exempt, never more than two)
            }
            if (self::sentToday() >= max(0, (int) Settings::get('followups.daily_cap'))) {
                return 0; // daily cap: the rest waits for tomorrow
            }
            if ((int) Cache::get('followups:wa-next-at', 0) > now()->getTimestamp()) {
                return 0; // spacing
            }
            $sender = Followups::sender();
            if (! $sender || $sender->status !== 'connected') {
                $m->forceFill(['error' => 'Waiting: the sending number is not connected'])->save();

                return 0;
            }
            $ws = Workspace::withoutGlobalScopes()->find($sender->workspace_id);
            try {
                $msg = $this->current->runAs($ws, fn () => $this->direct->send($sender, $m->to, ['type' => 'text', 'text' => $m->body], 'followup'));
                $m->forceFill(['message_id' => $msg->id])->save(); // also saves a re-rendered journey body
                Followups::markSent($m);
            } catch (SendRefused $e) {
                $m->forceFill(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 300)])->save();
            }
            $gapMin = max(30, (int) Settings::get('followups.gap_min'));
            $gap = random_int($gapMin, max($gapMin, (int) Settings::get('followups.gap_max')));
            Cache::put('followups:wa-next-at', now()->getTimestamp() + $gap, $gap + 60);

            return 1; // one per run
        }

        return 0;
    }

    private function emails(): int
    {
        $sent = 0;
        $from = Followups::mailFrom();
        foreach (FollowupMessage::with('person')->where('channel', 'email')->where('status', 'queued')->orderBy('id')->limit(20)->get() as $m) {
            if ($why = $this->blocked($m)) {
                $m->forceFill(['status' => 'cancelled', 'error' => $why])->save();

                continue;
            }
            if ($this->windowed($m) && ! Followups::inWindow()) {
                continue;
            }
            try {
                Mail::to($m->to)->send($m->journey_step ? JourneyMail::for($m) : new FollowupMail((string) $m->subject, $m->body, $from));
                Followups::markSent($m);
                $sent++;
            } catch (\Throwable $e) {
                report($e);
                $m->forceFill(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 300)])->save();
            }
        }

        return $sent;
    }

    /** Delivery status of sent WhatsApp follow-ups, from the chat message's ticks. */
    public static function refreshStatuses(): void
    {
        FollowupMessage::where('channel', 'whatsapp')->whereIn('status', ['sent', 'delivered'])->whereNotNull('message_id')->where('sent_at', '>=', now()->subDays(7))
            ->each(function (FollowupMessage $m) {
                $s = Message::withoutGlobalScopes()->whereKey($m->message_id)->value('status');
                if (in_array($s, ['delivered', 'read', 'failed'], true) && $s !== $m->status) {
                    $m->forceFill(['status' => $s])->save();
                }
            });
    }
}
