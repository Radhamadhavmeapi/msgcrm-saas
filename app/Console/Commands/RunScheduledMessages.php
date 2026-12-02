<?php

namespace App\Console\Commands;

use App\Jobs\SendGroupPost;
use App\Jobs\SendStatusPost;
use App\Models\Contact;
use App\Models\DateGreeting;
use App\Models\GroupPost;
use App\Models\ScheduledMessage;
use App\Models\StatusPost;
use App\Models\Warmup;
use App\Models\Workspace;
use App\Support\Automation\AutomationCampaign;
use App\Support\Numbers\WarmupRunner;
use App\Support\Tenancy\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

/** Every minute: due scheduled / recurring messages, and today's birthday/anniversary greetings. */
class RunScheduledMessages extends Command
{
    protected $signature = 'automation:run';

    protected $description = 'Send due scheduled messages and date greetings';

    public function handle(CurrentWorkspace $current): int
    {
        foreach (ScheduledMessage::withoutGlobalScopes()->where('status', 'active')->where('next_run_at', '<=', now())->get() as $s) {
            try {
                $current->runAs(Workspace::findOrFail($s->workspace_id), function () use ($s) {
                    // Claim the run first so a slow send never runs twice.
                    $next = $s->computeNext(CarbonImmutable::now());
                    $s->forceFill(['next_run_at' => $next, 'last_run_at' => now(), 'runs' => $s->runs + 1, 'status' => $next ? 'active' : 'done'])->save();
                    AutomationCampaign::launch($s->name.' · '.now($s->timezone)->format('d M H:i'), $s->wa_number_id, $s->template_id, $s->text, $s->audience, $s->created_by);
                });
            } catch (Throwable $e) {
                report($e);
            }
        }

        foreach (GroupPost::withoutGlobalScopes()->where('status', 'scheduled')->where('scheduled_at', '<=', now())->limit(200)->get() as $post) {
            $post->forceFill(['status' => 'sending'])->save();
            SendGroupPost::dispatch($post->id);
        }

        foreach (\App\Models\ChannelPost::withoutGlobalScopes()->where('status', 'scheduled')->where('scheduled_at', '<=', now())->limit(200)->get() as $post) {
            $post->forceFill(['status' => 'sending'])->save();
            \App\Jobs\SendChannelPost::dispatch($post->id);
        }

        foreach (StatusPost::withoutGlobalScopes()->where('status', 'scheduled')->where('scheduled_at', '<=', now())->limit(100)->get() as $post) {
            SendStatusPost::dispatch($post->id);
        }

        foreach (Warmup::withoutGlobalScopes()->where('status', 'active')->get() as $w) {
            try {
                $current->runAs(Workspace::findOrFail($w->workspace_id), fn () => app(WarmupRunner::class)->step($w));
            } catch (Throwable $e) {
                report($e);
            }
        }

        foreach (DateGreeting::withoutGlobalScopes()->where('is_active', true)->get() as $g) {
            try {
                $now = CarbonImmutable::now($g->timezone ?: 'Asia/Kolkata');
                if ($now->format('H:i') < $g->time || $g->last_run_on?->toDateString() === $now->toDateString()) {
                    continue;
                }

                $current->runAs(Workspace::findOrFail($g->workspace_id), function () use ($g, $now) {
                    $g->forceFill(['last_run_on' => $now->toDateString()])->save();
                    $md = $now->format('m-d');
                    $ids = Contact::whereNotNull('custom_fields->'.$g->field_key)->whereNull('opted_out_at')->get(['id', 'custom_fields'])
                        ->filter(fn ($c) => is_string($v = $c->custom_fields[$g->field_key] ?? null) && strlen($v) >= 10 && substr($v, 5, 5) === $md)
                        ->pluck('id')->all();

                    if ($ids) {
                        AutomationCampaign::launch($g->name.' · '.$now->format('d M'), $g->wa_number_id, $g->template_id, $g->text, ['contact_ids' => $ids]);
                        $g->forceFill(['sent_total' => $g->sent_total + count($ids)])->save();
                    }
                });
            } catch (Throwable $e) {
                report($e);
            }
        }

        return self::SUCCESS;
    }
}
