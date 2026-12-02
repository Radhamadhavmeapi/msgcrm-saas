<?php

namespace App\Http\Controllers\App\Crm;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\ContactTask;
use App\Models\Deal;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/** "My tasks": overdue / today / upcoming / done, with reminders (in-app + push, see crm:task-reminders). */
class TaskController extends Controller
{
    public function index(Request $request, CurrentWorkspace $current): Response
    {
        $ws = $current->get();
        $scope = $request->query('who') === 'all' && $request->user()->can('update', $ws) ? 'all' : ($request->integer('user') && $request->user()->can('update', $ws) ? 'user' : 'mine');
        $tz = $ws->timezone ?: 'Asia/Kolkata';
        $todayEnd = now($tz)->endOfDay()->utc();
        $todayStart = now($tz)->startOfDay()->utc();
        $base = fn () => ContactTask::query()->with(['assignee:id,name', 'contact:id,name,phone', 'deal:id,title'])
            ->when($scope === 'mine', fn ($q) => $q->where('user_id', $request->user()->id))
            ->when($scope === 'user', fn ($q) => $q->where('user_id', $request->integer('user')));
        $card = fn (ContactTask $t) => [...DealController::taskCard($t), 'contact' => $t->contact?->only(['id', 'name', 'phone']), 'deal' => $t->deal?->only(['id', 'title'])];

        return Inertia::render('tasks/index', [
            'groups' => [
                'overdue' => $base()->whereNull('done_at')->where('due_at', '<', $todayStart)->orderBy('due_at')->limit(200)->get()->map($card),
                'today' => $base()->whereNull('done_at')->whereBetween('due_at', [$todayStart, $todayEnd])->orderBy('due_at')->get()->map($card),
                'upcoming' => $base()->whereNull('done_at')->where(fn ($q) => $q->where('due_at', '>', $todayEnd)->orWhereNull('due_at'))->orderByRaw('due_at is null')->orderBy('due_at')->limit(200)->get()->map($card),
                'done' => $base()->whereNotNull('done_at')->where('done_at', '>=', now()->subDays(7))->latest('done_at')->limit(50)->get()->map($card),
            ],
            'scope' => $scope,
            'userFilter' => $scope === 'user' ? $request->integer('user') : null,
            'members' => $ws->users()->orderBy('name')->get(['users.id', 'users.name'])->map->only(['id', 'name']),
            'canSeeAll' => $request->user()->can('update', $ws),
        ]);
    }

    /** Standalone task, or for a contact / deal. */
    public function store(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $data = self::validateTask($request, $current) + $request->validate(['contact_id' => ['nullable', 'integer'], 'deal_id' => ['nullable', 'integer']]);
        $deal = ! empty($data['deal_id']) ? Deal::findOrFail($data['deal_id']) : null;
        $contactId = ! empty($data['contact_id']) ? Contact::findOrFail($data['contact_id'])->id : $deal?->contact_id;
        $t = ContactTask::create([...$data, 'contact_id' => $contactId, 'deal_id' => $deal?->id, 'user_id' => $data['user_id'] ?? $request->user()->id, 'created_by' => $request->user()->id]);
        $deal?->log('task', ['title' => $t->title, 'due_at' => $t->due_at?->toIso8601String()]);

        return back()->with('success', __('Task added.'));
    }

    public function update(Request $request, CurrentWorkspace $current, int $task): RedirectResponse
    {
        $t = ContactTask::findOrFail($task);
        if ($request->has('done')) {
            $t->forceFill(['done_at' => $request->boolean('done') ? now() : null])->save();
            $request->boolean('done') && $t->deal?->log('task_done', ['title' => $t->title]);
        } else {
            $t->fill(self::validateTask($request, $current, partial: true))->forceFill(['reminded_at' => null])->save();
        }

        return back();
    }

    public function destroy(int $task): RedirectResponse
    {
        ContactTask::findOrFail($task)->delete();

        return back();
    }

    /** @return array<string, mixed> */
    public static function validateTask(Request $request, CurrentWorkspace $current, bool $partial = false): array
    {
        $data = $request->validate([
            'title' => [$partial ? 'sometimes' : 'required', 'string', 'max:200'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'due_at' => ['sometimes', 'nullable', 'date'],
            'remind_minutes' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:43200'], // remind this long before due
            'user_id' => ['sometimes', 'nullable', 'integer'],
        ]);
        ! empty($data['user_id']) && abort_unless($current->get()->users()->whereKey($data['user_id'])->exists(), 422);
        if (array_key_exists('due_at', $data)) {
            $tz = $current->get()->timezone ?: 'Asia/Kolkata';
            $data['due_at'] = $data['due_at'] ? Carbon::parse($data['due_at'], $tz)->utc() : null;
            $data['remind_at'] = $data['due_at']?->copy()->subMinutes((int) ($data['remind_minutes'] ?? 0));
        }
        unset($data['remind_minutes']);

        return $data;
    }
}
