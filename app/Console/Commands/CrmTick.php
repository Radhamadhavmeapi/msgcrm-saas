<?php

namespace App\Console\Commands;

use App\Models\ContactTask;
use App\Models\Conversation;
use App\Models\PushSubscription;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\AppNotification;
use App\Support\Branding\BrandContext;
use App\Support\Crm\StageSync;
use App\Support\Inbox\Inbox;
use App\Support\Push\WebPushSender;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\App;
use Throwable;

/** Every minute: task reminders (in-app + push) and snoozed chats coming back; daily: optional contact "Inactive" sweep. */
class CrmTick extends Command
{
    protected $signature = 'crm:tick';

    protected $description = 'Send due task reminders and wake snoozed Live Chat conversations';

    public function handle(WebPushSender $push, CurrentWorkspace $current): int
    {
        // Task reminders.
        ContactTask::withoutGlobalScopes()->with(['assignee', 'contact:id,name,phone', 'deal:id,title'])
            ->whereNull('done_at')->whereNull('reminded_at')->whereNotNull('remind_at')->where('remind_at', '<=', now())->whereNotNull('user_id')
            ->limit(500)->get()
            ->each(function (ContactTask $t) use ($push) {
                $t->forceFill(['reminded_at' => now()])->save();
                $user = $t->assignee;
                $ws = Workspace::find($t->workspace_id);
                if (! $user || ! $ws) {
                    return;
                }
                $url = $t->deal_id ? '/deals/'.$t->deal_id : ($t->contact_id ? '/contacts/'.$t->contact_id : '/tasks');
                $prev = App::getLocale();
                try {
                    App::setLocale($user->locale ?: $prev);
                    $about = $t->deal?->title ?? $t->contact?->name ?? ($t->contact ? '+'.$t->contact->phone : null);
                    $title = __('Task due: :title', ['title' => $t->title]);
                    $body = $about ? __('For :about', ['about' => $about]) : __('Open My tasks to see it.');
                    BrandContext::forWorkspace($ws, fn () => $user->notify(new AppNotification('task', $title, $body, $url)));
                    $push->send(PushSubscription::where('user_id', $user->id)->get(), ['title' => $title, 'body' => $body, 'url' => $url, 'tag' => 'task-'.$t->id]);
                } catch (Throwable $e) {
                    report($e);
                } finally {
                    App::setLocale($prev);
                }
            });

        // Snoozed chats whose time has come reopen (a new message reopens them earlier).
        Conversation::withoutGlobalScopes()->where('status', 'snoozed')->where('snoozed_until', '<=', now())->limit(500)->get()
            ->each(function (Conversation $c) use ($current) {
                $c->forceFill(['status' => 'open', 'snoozed_until' => null])->save();
                $ws = Workspace::find($c->workspace_id);
                $ws && $current->runAs($ws, fn () => Inbox::push($c));
            });

        // Once a day (03:10): optional "Inactive N days after all deals were lost" (Settings → Pipelines, off by default).
        if (now()->format('H:i') === '03:10') {
            Workspace::query()->whereNotNull('crm_settings')->where('crm_settings', 'like', '%inactive_days%')->get()
                ->each(fn (Workspace $ws) => rescue(fn () => $current->runAs($ws, fn () => StageSync::sweepInactive($ws))));
        }

        return self::SUCCESS;
    }
}
