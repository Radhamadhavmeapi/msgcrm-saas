<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Settings\Settings;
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
            'kinds' => collect(User::NOTIFICATION_KINDS)->map(fn ($k) => ['key' => $k, 'email' => $u->wantsNotification($k, 'email'), 'whatsapp' => $u->wantsNotification($k, 'whatsapp')]),
            'phone' => $u->phone,
            'whatsappAvailable' => (bool) Settings::get('billing.reminder_number_id'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['prefs' => ['array'], 'prefs.*.email' => ['boolean'], 'prefs.*.whatsapp' => ['boolean']]);
        $prefs = collect($data['prefs'] ?? [])->only(User::NOTIFICATION_KINDS)->map(fn ($p) => ['email' => (bool) ($p['email'] ?? false), 'whatsapp' => (bool) ($p['whatsapp'] ?? false)])->all();
        $request->user()->forceFill(['notification_prefs' => $prefs])->save();
        $this->toast(__('Notification settings saved.'));

        return back();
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
