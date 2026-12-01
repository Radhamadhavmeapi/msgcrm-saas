<?php

namespace App\Http\Controllers\App\Groups;

use App\Http\Controllers\Controller;
use App\Jobs\SendGroupPost;
use App\Models\Contact;
use App\Models\GroupPost;
use App\Models\Media;
use App\Models\MessageTemplate;
use App\Models\Tag;
use App\Models\WaGroup;
use App\Models\WaNumber;
use App\Services\EngineException;
use App\Services\WhatsAppEngine;
use App\Support\Audit;
use App\Support\Tenancy\CurrentWorkspace;
use App\Support\Usage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * WhatsApp groups of the workspace's numbers. Viewing for members; posting, creating, editing and
 * adding people for owners/admins. Adding participants is capped (20 per request, 100 a day per
 * number) and only works where the number is a group admin.
 */
class GroupController extends Controller
{
    public const DAILY_ADD_CAP = 100;

    public function __construct(private readonly WhatsAppEngine $engine) {}

    public function index(Request $request, CurrentWorkspace $current): Response
    {
        $numbers = WaNumber::orderBy('id')->get(['id', 'name', 'phone', 'status']);
        $numberId = $request->integer('number') ?: $numbers->firstWhere('status', 'connected')?->id ?? $numbers->first()?->id;

        return Inertia::render('groups/index', [
            'numbers' => $numbers,
            'numberId' => $numberId,
            'groups' => $numberId ? WaGroup::where('wa_number_id', $numberId)->orderByDesc('is_admin')->orderBy('subject')->get() : [],
            'posts' => GroupPost::latest('id')->limit(30)->get(),
            'templates' => MessageTemplate::orderBy('name')->get(['id', 'name', 'type']),
            'tags' => Tag::orderBy('name')->get(['id', 'name', 'color']),
            'timezone' => $current->get()->timezone,
            'canManage' => $request->user()->can('update', $current->get()),
        ]);
    }

    public function sync(CurrentWorkspace $current, int $number): RedirectResponse
    {
        $n = $this->connected($number);
        $groups = $this->engineCall(fn () => $this->engine->groups($n));
        $seen = [];

        foreach ($groups as $g) {
            if (! preg_match('/^[\d-]{5,40}@g\.us$/', (string) ($g['id'] ?? ''))) {
                continue;
            }
            $seen[] = $g['id'];
            WaGroup::updateOrCreate(['wa_number_id' => $n->id, 'jid' => $g['id']], [
                'subject' => mb_substr((string) ($g['subject'] ?? ''), 0, 150), 'description' => $g['description'] ?? null,
                'size' => (int) ($g['size'] ?? 0), 'is_admin' => (bool) ($g['is_admin'] ?? false), 'announce' => (bool) ($g['announce'] ?? false), 'synced_at' => now(),
            ]);
        }
        WaGroup::where('wa_number_id', $n->id)->whereNotIn('jid', $seen)->delete();

        return back()->with('success', __(':count groups found.', ['count' => count($seen)]));
    }

    /** Members (live from WhatsApp) + invite link for the group drawer. */
    public function show(int $group): JsonResponse
    {
        $g = WaGroup::findOrFail($group);
        $n = $this->connected($g->wa_number_id);
        $data = $this->engineCall(fn () => $this->engine->group($n, $g->jid));
        $phones = collect($data['participants'] ?? [])->pluck('phone')->filter()->values();
        $known = Contact::whereIn('phone', $phones)->pluck('name', 'phone');

        return response()->json([
            'members' => collect($data['participants'] ?? [])->map(fn ($p) => ['phone' => $p['phone'], 'admin' => $p['admin'], 'name' => $p['phone'] ? ($known[$p['phone']] ?? null) : null, 'is_contact' => $p['phone'] && $known->has($p['phone'])]),
            'invite' => $g->is_admin ? rescue(fn () => $this->engine->groupInvite($n, $g->jid), null, false) : null,
        ]);
    }

    public function importMembers(Request $request, CurrentWorkspace $current, int $group): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $g = WaGroup::findOrFail($group);
        $n = $this->connected($g->wa_number_id);
        $data = $request->validate(['tag' => ['nullable', 'string', 'max:50']]);
        $phones = collect($this->engineCall(fn () => $this->engine->group($n, $g->jid))['participants'] ?? [])->pluck('phone')->filter()->reject(fn ($p) => $p === $n->phone)->unique()->values();

        $tag = Tag::firstOrCreate(['name' => mb_substr($data['tag'] ?: 'Group: '.$g->subject, 0, 50)], ['color' => '#14b8a6']);
        $limit = $current->get()->planLimits()['max_contacts'] ?? null;
        $room = $limit === null ? PHP_INT_MAX : max(0, $limit - Usage::for($current->get())['contacts']);
        $existing = Contact::withTrashed()->whereIn('phone', $phones)->get()->keyBy('phone');
        $created = 0;

        foreach ($phones as $phone) {
            $c = $existing[$phone] ?? null;
            if (! $c && $room-- <= 0) {
                continue;
            }
            if (! $c) {
                $c = Contact::create(['phone' => $phone, 'source' => 'group']);
                $created++;
            } elseif ($c->trashed()) {
                continue;
            }
            DB::table('contact_tag')->insertOrIgnore(['contact_id' => $c->id, 'tag_id' => $tag->id]);
        }
        Audit::log('group.members_imported', $g, ['members' => $phones->count(), 'created' => $created]);

        return back()->with('success', __(':count members saved to contacts with the tag ":tag" (:new new).', ['count' => $phones->count(), 'tag' => $tag->name, 'new' => $created]));
    }

    public function exportMembers(CurrentWorkspace $current, int $group): StreamedResponse
    {
        $this->authorize('update', $current->get());
        $g = WaGroup::findOrFail($group);
        $n = $this->connected($g->wa_number_id);
        $members = $this->engineCall(fn () => $this->engine->group($n, $g->jid))['participants'] ?? [];
        $names = Contact::whereIn('phone', collect($members)->pluck('phone')->filter())->pluck('name', 'phone');
        Audit::log('group.members_exported', $g, ['count' => count($members)]);

        return response()->streamDownload(function () use ($members, $names) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['phone', 'name', 'admin'], escape: '');
            foreach ($members as $m) {
                $name = $m['phone'] ? (string) ($names[$m['phone']] ?? '') : '';
                fputcsv($out, [$m['phone'] ? '+'.$m['phone'] : '(hidden)', preg_match('/^[=+\-@]/', $name) ? "'".$name : $name, $m['admin'] ?? ''], escape: '');
            }
            fclose($out);
        }, 'group-'.$g->id.'-members.csv', ['Content-Type' => 'text/csv']);
    }

    public function create(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $data = $request->validate(['number_id' => ['required', 'integer'], 'subject' => ['required', 'string', 'max:100'], 'contact_ids' => ['required', 'array', 'min:1', 'max:20'], 'contact_ids.*' => ['integer']]);
        $n = $this->connected($data['number_id']);
        $phones = Contact::whereIn('id', $data['contact_ids'])->whereNull('opted_out_at')->pluck('phone')->all();

        if (! $phones) {
            throw ValidationException::withMessages(['contact_ids' => __('Choose contacts who have not opted out.')]);
        }

        $this->consumeAdds($n, count($phones));
        $g = $this->engineCall(fn () => $this->engine->createGroup($n, $data['subject'], $phones));
        Audit::log('group.created', $n, ['subject' => $data['subject'], 'members' => count($phones)]);
        $this->sync($current, $n->id);

        return back()->with('success', __('Group ":name" created.', ['name' => $data['subject']]));
    }

    public function update(Request $request, CurrentWorkspace $current, int $group): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $g = WaGroup::findOrFail($group);
        abort_unless($g->is_admin, 403, __('Only group admins can change this.'));
        $n = $this->connected($g->wa_number_id);
        $data = $request->validate(['subject' => ['nullable', 'string', 'max:100'], 'description' => ['nullable', 'string', 'max:2048'], 'photo_id' => ['nullable', 'integer']]);

        $changes = array_filter(['subject' => $data['subject'] ?? null, 'description' => $data['description'] ?? null], fn ($v) => $v !== null);
        if (! empty($data['photo_id'])) {
            $media = Media::where('kind', 'image')->findOrFail($data['photo_id']);
            $changes['photo'] = ['url' => $media->engineUrl(), 'mime' => $media->mime];
        }
        $this->engineCall(fn () => $this->engine->updateGroup($n, $g->jid, $changes));
        $g->fill(array_intersect_key($changes, array_flip(['subject', 'description'])))->save();
        Audit::log('group.updated', $g, ['fields' => array_keys($changes)]);

        return back()->with('success', __('Group updated.'));
    }

    public function addParticipants(Request $request, CurrentWorkspace $current, int $group): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $g = WaGroup::findOrFail($group);
        abort_unless($g->is_admin, 403, __('Only group admins can add people.'));
        $n = $this->connected($g->wa_number_id);
        $data = $request->validate(['contact_ids' => ['required', 'array', 'min:1', 'max:20'], 'contact_ids.*' => ['integer']]);
        $phones = Contact::whereIn('id', $data['contact_ids'])->whereNull('opted_out_at')->pluck('phone')->all();

        if (! $phones) {
            throw ValidationException::withMessages(['contact_ids' => __('Choose contacts who have not opted out.')]);
        }

        $this->consumeAdds($n, count($phones));
        $results = $this->engineCall(fn () => $this->engine->addToGroup($n, $g->jid, $phones));
        $added = collect($results)->where('status', '200')->count();
        Audit::log('group.participants_added', $g, ['requested' => count($phones), 'added' => $added]);

        return back()->with('success', __(':added of :count people added. Others may need an invite link (privacy settings).', ['added' => $added, 'count' => count($phones)]));
    }

    public function resetInvite(CurrentWorkspace $current, int $group): JsonResponse
    {
        $this->authorize('update', $current->get());
        $g = WaGroup::findOrFail($group);
        abort_unless($g->is_admin, 403);
        $code = $this->engineCall(fn () => $this->engine->groupInvite($this->connected($g->wa_number_id), $g->jid, true));
        Audit::log('group.invite_reset', $g);

        return response()->json(['invite' => $code]);
    }

    public function storePost(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $data = $request->validate([
            'number_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:120'],
            'group_ids' => ['required', 'array', 'min:1', 'max:100'],
            'group_ids.*' => ['integer'],
            'template_id' => ['nullable', 'integer'],
            'text' => ['nullable', 'string', 'max:4096'],
            'media_id' => ['nullable', 'integer'],
            'repeat' => ['required', Rule::in(['none', 'daily', 'weekly'])],
            'schedule_at' => ['nullable', 'date'],
        ]);
        $n = WaNumber::findOrFail($data['number_id']);
        $jids = WaGroup::where('wa_number_id', $n->id)->whereIn('id', $data['group_ids'])->pluck('jid')->all();

        if (! $jids) {
            throw ValidationException::withMessages(['group_ids' => __('Choose at least one group of this number.')]);
        }
        if (empty($data['template_id']) && blank($data['text'] ?? null) && empty($data['media_id'])) {
            throw ValidationException::withMessages(['text' => __('Write a message or choose a template.')]);
        }

        $at = ! empty($data['schedule_at']) ? Carbon::parse($data['schedule_at'], $current->get()->timezone)->utc() : now();
        $post = GroupPost::create([
            'wa_number_id' => $n->id, 'name' => $data['name'], 'group_jids' => $jids,
            'template_id' => ! empty($data['template_id']) ? MessageTemplate::findOrFail($data['template_id'])->id : null,
            'text' => $data['text'] ?? null, 'media_id' => ! empty($data['media_id']) ? Media::findOrFail($data['media_id'])->id : null,
            'repeat' => $data['repeat'], 'scheduled_at' => $at, 'status' => $at->isFuture() ? 'scheduled' : 'sending', 'created_by' => $request->user()->id,
        ]);
        Audit::log('group.post_created', $post, ['groups' => count($jids), 'repeat' => $post->repeat]);

        if ($post->status === 'sending') {
            SendGroupPost::dispatch($post->id);
        }

        return back()->with('success', $post->status === 'sending' ? __('Posting to :count groups (with pauses between them).', ['count' => count($jids)]) : __('Group post scheduled.'));
    }

    public function cancelPost(CurrentWorkspace $current, int $post): RedirectResponse
    {
        $this->authorize('update', $current->get());
        GroupPost::findOrFail($post)->forceFill(['status' => 'cancelled'])->save();

        return back();
    }

    private function connected(int $numberId): WaNumber
    {
        $n = WaNumber::findOrFail($numberId);

        if ($n->status !== 'connected') {
            throw ValidationException::withMessages(['number' => __('This number is not connected.')]);
        }

        return $n;
    }

    private function consumeAdds(WaNumber $n, int $count): void
    {
        $key = 'group-adds:'.$n->id.':'.now()->toDateString();
        $used = (int) Cache::get($key, 0);

        if ($used + $count > self::DAILY_ADD_CAP) {
            throw ValidationException::withMessages(['contact_ids' => __('To protect your number, at most :cap people can be added to groups per day (:left left today).', ['cap' => self::DAILY_ADD_CAP, 'left' => max(0, self::DAILY_ADD_CAP - $used)])]);
        }

        Cache::put($key, $used + $count, now()->endOfDay());
    }

    private function engineCall(callable $fn): mixed
    {
        try {
            return $fn();
        } catch (EngineException $e) {
            throw ValidationException::withMessages(['number' => match ($e->getCode()) {
                409 => __('This number is not connected.'),
                403 => __('WhatsApp refused: this number is not allowed to do that in the group.'),
                default => __('WhatsApp did not respond (:reason).', ['reason' => $e->getMessage()]),
            }]);
        }
    }
}
