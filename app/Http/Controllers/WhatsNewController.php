<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\User;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** "What's new": the product changelog (announcements marked for it), with an unread dot. */
class WhatsNewController extends Controller
{
    /** @return Collection<int, Announcement> */
    private static function entries(User $user): Collection
    {
        $ws = app(CurrentWorkspace::class)->get();
        $role = $ws ? $user->roleIn($ws)?->value : null;

        return Announcement::where('in_changelog', true)->where('is_active', true)->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->latest('id')->limit(50)->get()->filter(fn (Announcement $a) => $user->isPlatformAdmin() || $a->targets($ws, $role))->values();
    }

    public static function unread(User $user): int
    {
        return self::entries($user)->filter(fn (Announcement $a) => ! $user->changelog_seen_at || ($a->starts_at ?? $a->created_at)->gt($user->changelog_seen_at))->count();
    }

    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $seen = $user->changelog_seen_at;
        $entries = self::entries($user)->map(fn (Announcement $a) => [
            ...$a->only(['id', 'title', 'body', 'level']), 'date' => ($a->starts_at ?? $a->created_at)->toIso8601String(),
            'new' => ! $seen || ($a->starts_at ?? $a->created_at)->gt($seen),
        ]);
        $user->forceFill(['changelog_seen_at' => now()])->save();

        return Inertia::render('whats-new', ['entries' => $entries]);
    }
}
