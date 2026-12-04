<?php

namespace App\Support\Crm;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Deal;
use App\Models\MarketingLead;
use App\Models\PartnerPlan;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Audit;
use App\Support\Settings\Settings;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * People ↔ deals (docs/CONTACTS_DEALS.md): "Add to pipeline" (one or many contacts, with a duplicate guard), its
 * defaults (title, value from the person's plan when known, last pipeline used), the open-deal badges on contact
 * cards, and per-user board preferences (users.crm_prefs, keyed by workspace).
 */
class ContactDeals
{
    /**
     * Create a deal for a contact in a stage. Without $force, an open deal for the same person in the same pipeline
     * is returned as the duplicate instead of creating a second one.
     *
     * @param  array{title?: ?string, value?: mixed, owner_id?: ?int, expected_close_on?: ?string}  $opts
     * @return array{deal: ?Deal, duplicate: ?Deal}
     */
    public static function add(Contact $contact, PipelineStage $stage, array $opts, User $by, bool $force = false): array
    {
        $pipeline = Pipeline::findOrFail($stage->pipeline_id);
        $dup = self::openDeal($contact->id, $pipeline->id);
        if ($dup && ! $force) {
            return ['deal' => null, 'duplicate' => $dup];
        }
        $ws = $contact->workspace ?? Workspace::findOrFail($contact->workspace_id);
        $value = $opts['value'] ?? null;
        $deal = Deal::create([
            'pipeline_id' => $pipeline->id,
            'stage_id' => $stage->id,
            'contact_id' => $contact->id,
            'company_id' => $contact->company_id,
            'owner_id' => $opts['owner_id'] ?? $by->id,
            'title' => Str::limit(trim((string) ($opts['title'] ?? '')) ?: self::defaultTitle($contact, $pipeline), 180, ''),
            'value' => $value === null || $value === '' ? (self::planValue($contact) ?? 0) : (float) $value,
            'currency' => CrmSettings::get($ws, 'currency'),
            'expected_close_on' => $opts['expected_close_on'] ?? null,
            'source' => $contact->source,
            'status' => $stage->type,
            'stage_entered_at' => now(),
            'closed_at' => $stage->type === 'open' ? null : now(),
            'created_by' => $by->id,
        ]);
        $deal->log('created', ['stage' => $stage->name, 'value' => (float) $deal->value, 'via' => 'add_to_pipeline'], $by->id);
        Audit::log('deal.created', $deal, ['title' => $deal->title, 'via' => 'add_to_pipeline', 'duplicate_of' => $dup?->id]);
        self::afterCreate($deal);
        self::rememberPipeline($by, $ws->id, $pipeline->id);

        return ['deal' => $deal, 'duplicate' => $dup];
    }

    /** Every new deal, wherever it was created: sync the person's stage and refresh their lead score. */
    public static function afterCreate(Deal $deal): void
    {
        $deal->status === 'open' ? StageSync::dealOpened($deal) : StageSync::dealClosed($deal);
        $deal->contact && LeadScore::recalc($deal->contact);
    }

    public static function openDeal(int $contactId, int $pipelineId): ?Deal
    {
        return Deal::where('contact_id', $contactId)->where('pipeline_id', $pipelineId)->where('status', 'open')->with('stage')->latest('id')->first();
    }

    /** "<Business or Name> – <pipeline>". */
    public static function defaultTitle(Contact $c, Pipeline $p): string
    {
        $who = trim((string) ($c->company ?: $c->name)) ?: '+'.$c->phone;

        return $who.' – '.$p->name;
    }

    /**
     * The person's plan price when known (platform workspace only, where contacts are MsgCRM leads and customers):
     * the partner plan fee they applied for, else the yearly price of the plan on the workspace they own
     * (e.g. ₹7,188 for Starter yearly). Null when unknown.
     */
    public static function planValue(Contact $c): ?float
    {
        if ((int) Settings::get('marketing.workspace_id') !== (int) $c->workspace_id) {
            return null;
        }
        $lead = MarketingLead::where('workspace_id', $c->workspace_id)->where('contact_id', $c->id)->latest('id')->first();
        if ($lead?->partner_plan && ($fee = PartnerPlan::where('slug', $lead->partner_plan)->value('fee'))) {
            return (float) $fee;
        }
        $user = $lead?->user ?? User::whereIn('phone', [$c->phone, '+'.$c->phone])->first();
        $plan = $user ? Workspace::where('owner_id', $user->id)->whereNotNull('plan_id')->with('plan')->latest('id')->first()?->plan : null;
        if (! $plan || (float) $plan->price <= 0) {
            return null;
        }

        return (float) ($plan->price_yearly > 0 ? $plan->price_yearly : ($plan->interval === 'year' ? $plan->price : $plan->price * 12));
    }

    /**
     * Open deals per contact, for the badges on contact cards: pipeline · stage · value, newest first.
     *
     * @param  iterable<int>  $contactIds
     * @return Collection<int, list<array<string, mixed>>> keyed by contact id
     */
    public static function badges(iterable $contactIds): Collection
    {
        $ids = collect($contactIds)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return collect();
        }

        return Deal::whereIn('contact_id', $ids)->where('status', 'open')->with(['stage:id,name,color', 'pipeline:id,name'])->latest('id')->limit(2000)->get()
            ->groupBy('contact_id')
            ->map(fn (Collection $ds) => $ds->map(fn (Deal $d) => [
                'id' => $d->id, 'title' => $d->title, 'pipeline_id' => $d->pipeline_id, 'pipeline' => $d->pipeline?->name, 'stage' => $d->stage?->name,
                'color' => $d->stage?->color ?? '#94a3b8', 'value' => (float) $d->value, 'currency' => $d->currency,
            ])->values()->all());
    }

    /**
     * Chat state per contact for deal cards: unread count and last-message preview of their latest conversation.
     *
     * @param  iterable<int>  $contactIds
     * @return Collection<int, array{unread: int, preview: ?string, conversation_id: int}>
     */
    public static function chats(iterable $contactIds): Collection
    {
        $ids = collect($contactIds)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return collect();
        }

        return Conversation::whereIn('contact_id', $ids)->orderBy('last_message_at')->get(['id', 'contact_id', 'unread_count', 'last_message_preview'])
            ->keyBy('contact_id')
            ->map(fn (Conversation $c) => ['unread' => (int) $c->unread_count, 'preview' => $c->last_message_preview, 'conversation_id' => $c->id]);
    }

    // Per-user preferences (users.crm_prefs = {"<workspace id>": {"last_pipeline": 3, "filters": {"deals": {...}}}}).

    public static function pref(User $u, int $workspaceId, string $key, mixed $default = null): mixed
    {
        return data_get($u->crm_prefs ?? [], $workspaceId.'.'.$key, $default);
    }

    public static function setPref(User $u, int $workspaceId, string $key, mixed $value): void
    {
        $prefs = $u->crm_prefs ?? [];
        data_set($prefs, $workspaceId.'.'.$key, $value);
        $u->forceFill(['crm_prefs' => $prefs])->saveQuietly();
    }

    public static function rememberPipeline(User $u, int $workspaceId, int $pipelineId): void
    {
        self::pref($u, $workspaceId, 'last_pipeline') === $pipelineId || self::setPref($u, $workspaceId, 'last_pipeline', $pipelineId);
    }

    /**
     * Board filters saved per user: with filter keys in the request they are saved; with none (a plain visit) the
     * saved ones come back; ?reset=1 clears them.
     *
     * @param  array<string, mixed>  $given
     * @return array<string, mixed>
     */
    public static function rememberFilters(User $u, int $workspaceId, string $board, array $given, bool $reset): array
    {
        $key = 'filters.'.$board;
        if ($reset) {
            self::setPref($u, $workspaceId, $key, null);

            return [];
        }
        if ($given) {
            self::pref($u, $workspaceId, $key) === $given || self::setPref($u, $workspaceId, $key, $given);

            return $given;
        }

        return (array) self::pref($u, $workspaceId, $key, []);
    }
}
