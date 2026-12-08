<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Platform\PlatformWhatsApp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Which notices a user also wants by email and WhatsApp (in-app is always on). */
class NotificationPreferencesController extends Controller
{
    public function edit(Request $request): Response
    {
        $u = $request->user();

        return Inertia::render('settings/notifications', [
            'kinds' => collect(self::kindsFor($u))->map(fn ($k) => ['key' => $k, 'inapp' => $u->wantsNotification($k, 'inapp'), 'email' => $u->wantsNotification($k, 'email'), 'whatsapp' => $u->wantsNotification($k, 'whatsapp'), 'email_locked' => in_array($k, User::EMAIL_LOCKED, true)])->values(),
            'phone' => $u->phone,
            'whatsappAvailable' => PlatformWhatsApp::configured(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['prefs' => ['array'], 'prefs.*.inapp' => ['boolean'], 'prefs.*.email' => ['boolean'], 'prefs.*.whatsapp' => ['boolean']]);
        $u = $request->user();
        $prefs = collect($data['prefs'] ?? [])->only(self::kindsFor($u))->map(fn ($p, $k) => [
            'inapp' => (bool) ($p['inapp'] ?? true),
            'email' => in_array($k, User::EMAIL_LOCKED, true) || (bool) ($p['email'] ?? true), // receipts / security: always by e-mail
            'whatsapp' => (bool) ($p['whatsapp'] ?? true),
        ])->all();
        $u->forceFill(['notification_prefs' => [...(array) $u->notification_prefs, ...$prefs]])->save();
        $this->toast(__('Notification settings saved.'));

        return back();
    }

    /** @return list<string> */
    public static function kindsFor(User $u): array
    {
        return [...User::NOTIFICATION_KINDS, ...($u->is_super_admin && $u->email === PlatformWhatsApp::MASTER_EMAIL ? User::ADMIN_KINDS : [])];
    }

    /** Onboarding: finish/skip the tour, hide the checklist. */
    public function onboarding(Request $request): RedirectResponse
    {
        $data = $request->validate(['tour_done' => ['sometimes', 'boolean'], 'checklist_hidden' => ['sometimes', 'boolean']]);
        $u = $request->user();
        $u->forceFill(['onboarding' => [...($u->onboarding ?? []), ...$data]])->save();

        return back();
    }
}
