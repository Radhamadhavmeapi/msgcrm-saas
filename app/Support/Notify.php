<?php

namespace App\Support;

use App\Models\User;
use App\Models\Workspace;
use App\Notifications\AppNotification;
use App\Support\Branding\BrandContext;
use Illuminate\Support\Facades\App;
use Throwable;

/** Sends an AppNotification to a workspace's managers (or one user), in each user's own language and brand. */
class Notify
{
    /** One notice to one user under the brand of a workspace (white-label partner's name, links and e-mail sender). */
    public static function inBrand(?int $workspaceId, ?User $user, AppNotification $n): void
    {
        if (! $user) {
            return;
        }
        $ws = $workspaceId ? Workspace::withoutGlobalScopes()->find($workspaceId) : null;
        $ws ? BrandContext::forWorkspace($ws, fn () => $user->notify($n)) : $user->notify($n);
    }

    /**
     * @param  callable(): array{0: string, 1: string}  $text  returns [title, body]; called per recipient locale
     */
    public static function managers(Workspace $ws, string $kind, callable $text, ?string $url = null, ?User $only = null): void
    {
        $users = $only ? collect([$only]) : $ws->users()->wherePivotIn('role', ['owner', 'admin'])->get();

        foreach ($users as $u) {
            $prev = App::getLocale();
            try {
                App::setLocale($u->locale ?: $prev);
                [$title, $body] = $text();
                BrandContext::forWorkspace($ws, fn () => $u->notify(new AppNotification($kind, $title, $body, $url)));
            } catch (Throwable $e) {
                report($e); // mail/WhatsApp problems never break the job that triggered the notice
            } finally {
                App::setLocale($prev);
            }
        }
    }
}
