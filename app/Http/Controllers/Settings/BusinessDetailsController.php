<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Messaging\Variables;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Settings → Business details: fills {{business_name}}, {{business_website}}, {{payment_link}}, … */
class BusinessDetailsController extends Controller
{
    public function edit(Request $request, CurrentWorkspace $current): Response
    {
        $ws = $current->get();

        return Inertia::render('settings/business', [
            'business' => Variables::business($ws),
            'workspaceName' => $ws->name,
            'canUpdate' => $request->user()->can('update', $ws),
        ]);
    }

    public function update(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $ws = $current->get();
        $this->authorize('update', $ws);

        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:120'],
            'whatsapp' => ['nullable', 'string', 'regex:/^\+?[1-9]\d{9,14}$/'],
            'website' => ['nullable', 'url:https,http', 'max:255'],
            'support_email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'payment_link' => ['nullable', 'url:https,http,upi', 'max:500'],
        ], ['whatsapp.regex' => __('Use the number with country code, e.g. +919876543210.')]);

        if (filled($data['whatsapp'] ?? null)) {
            $data['whatsapp'] = '+'.ltrim($data['whatsapp'], '+');
        }
        $before = Variables::business($ws);
        $ws->forceFill(['business' => array_map(fn ($v) => $v === null ? '' : trim((string) $v), $data)])->save();
        Audit::log('workspace.business_updated', $ws, ['before' => $before, 'after' => Variables::business($ws)], workspaceId: $ws->id);

        $this->toast(__('Business details saved.'));

        return back();
    }
}
