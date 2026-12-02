<?php

namespace App\Http\Controllers;

use App\Models\ChatForm;
use App\Models\ChatLink;
use App\Models\ChatWidget;
use App\Models\Contact;
use App\Models\Workspace;
use App\Support\Audit;
use App\Support\Links\ClickTracker;
use App\Support\Messaging\TemplateRenderer;
use App\Support\Phone;
use App\Support\Tenancy\CurrentWorkspace;
use App\Support\Usage;
use App\Support\Webhooks\Webhooks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Public endpoints (no login): /c/{slug} redirects, /w/{key}.js widget script, /f/{slug} forms. */
class PublicLinkController extends Controller
{
    public function redirect(Request $request, string $slug): RedirectResponse
    {
        $link = ChatLink::withoutGlobalScopes()->where('slug', $slug)->where('is_active', true)->firstOrFail();
        ClickTracker::record($link, $request, (string) $request->query('src', 'link'));

        return redirect()->away($link->waUrl(), 302)->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex');
    }

    public function widget(string $key): Response
    {
        $w = ChatWidget::withoutGlobalScopes()->with(['link' => fn ($q) => $q->withoutGlobalScopes()])->where('key', $key)->first();

        if (! $w || ! $w->link || ! $w->link->is_active) {
            return response('/* widget not found */', 404, ['Content-Type' => 'application/javascript']);
        }

        $s = [...ChatWidget::DEFAULTS, ...$w->settings];
        $cfg = json_encode([
            'url' => $w->link->publicUrl().'?src=widget',
            'color' => $s['color'], 'position' => $s['position'] === 'left' ? 'left' : 'right',
            'greeting' => (string) $s['greeting'], 'button' => (string) $s['button_text'], 'agent' => (string) $s['agent_name'],
            'mobile' => (bool) $s['show_mobile'], 'delay' => (int) $s['delay'],
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return response(view('widget-js', ['cfg' => $cfg])->render(), 200, ['Content-Type' => 'application/javascript; charset=utf-8', 'Cache-Control' => 'public, max-age=300', 'Access-Control-Allow-Origin' => '*']);
    }

    public function form(string $slug): \Inertia\Response
    {
        $form = ChatForm::withoutGlobalScopes()->where('slug', $slug)->where('is_active', true)->firstOrFail();

        return Inertia::render('public/chat-form', [
            'form' => ['slug' => $form->slug, 'fields' => $form->fields, 'title' => $form->settings['title'] ?? $form->name, 'description' => $form->settings['description'] ?? null,
                'button' => $form->settings['button'] ?? null, 'consent' => $form->settings['consent_text'] ?? null],
        ]);
    }

    public function submit(Request $request, CurrentWorkspace $current, string $slug): \Symfony\Component\HttpFoundation\Response
    {
        $form = ChatForm::withoutGlobalScopes()->where('slug', $slug)->where('is_active', true)->firstOrFail();
        $rules = ['phone' => ['required', 'string', 'max:30'], 'consent' => ['accepted'], 'website' => ['prohibited']]; // "website" = honeypot
        foreach ($form->fields as $f) {
            // Keys like "custom.city" contain a dot: escape it, or validation would look for data.custom.city.
            $rules['data.'.str_replace('.', '\\.', $f['key'])] = [$f['required'] ? 'required' : 'nullable', 'string', $f['key'] === 'email' ? 'email' : 'max:1000', 'max:1000'];
        }
        $data = $request->validate($rules);
        $phone = Phone::normalize($data['phone']) ?? throw ValidationException::withMessages(['phone' => __('Enter a valid phone number with country code, e.g. +91 98765 43210.')]);
        $values = $data['data'] ?? [];

        // Anyone can post a public form: cap it per visitor and per form so a script cannot flood a CRM.
        $ipKey = 'form-submit:'.$form->id.':'.sha1((string) $request->ip());
        if (RateLimiter::tooManyAttempts($ipKey, 20) || RateLimiter::tooManyAttempts('form-submit:'.$form->id, 1000)) {
            throw ValidationException::withMessages(['phone' => __('This form has received too many submissions. Please try again tomorrow.')]);
        }
        RateLimiter::hit($ipKey, 86400);
        RateLimiter::hit('form-submit:'.$form->id, 86400);

        $contact = $current->runAs(Workspace::findOrFail($form->workspace_id), function () use ($form, $phone, $values) {
            $c = Contact::withTrashed()->where('phone', $phone)->first();
            $limit = Workspace::find($form->workspace_id)->planLimits()['max_contacts'] ?? null;

            if (! $c && $limit !== null && Usage::for(Workspace::find($form->workspace_id))['contacts'] >= $limit) {
                return null; // over the plan limit: still send them to WhatsApp
            }

            // The visitor is not authenticated: a submission may add to a contact, never overwrite it.
            if ($c?->trashed()) {
                Audit::log('form.submitted', null, ['form' => $form->slug, 'note' => 'deleted contact not restored'], actor: null, workspaceId: $form->workspace_id);

                return null; // the owner deleted this contact; a public form must not bring it back
            }
            $isNew = $c === null;
            $c ??= new Contact(['phone' => $phone, 'source' => 'form']);
            foreach (['name', 'email', 'company'] as $k) {
                if (! empty($values[$k]) && blank($c->{$k})) {
                    $c->{$k} = mb_substr($values[$k], 0, 150);
                }
            }
            $custom = collect($values)->filter(fn ($v, $k) => str_starts_with($k, 'custom.') && $v !== null && $v !== '')->mapWithKeys(fn ($v, $k) => [substr($k, 7) => mb_substr($v, 0, 500)])->all();
            $existing = array_filter($c->custom_fields ?? [], fn ($v) => $v !== null && $v !== '');
            $c->custom_fields = [...$custom, ...$existing]; // only empty fields are filled
            // Consent from the form applies to people the form creates; an existing contact's
            // opt-in/opt-out is never changed by someone who merely knows their number.
            if ($isNew) {
                $c->opted_in_at = now();
                $c->opt_in_source = 'form:'.$form->slug;
            }
            $c->save();
            if ($tag = $form->settings['tag_id'] ?? null) {
                DB::table('contact_tag')->insertOrIgnore(['contact_id' => $c->id, 'tag_id' => $tag]);
            }
            Audit::log('form.submitted', $c, ['form' => $form->slug], actor: null, workspaceId: $form->workspace_id);

            return $c;
        });

        ChatForm::withoutGlobalScopes()->whereKey($form->id)->increment('submissions');
        Webhooks::dispatch($form->workspace_id, 'form.submitted', ['form' => $form->slug, 'phone' => $phone, 'contact_id' => $contact?->id, 'fields' => $values]);
        $vars = ['name' => (string) ($values['name'] ?? ''), 'first_name' => explode(' ', trim((string) ($values['name'] ?? '')))[0] ?? '', 'phone' => '+'.$phone, 'email' => (string) ($values['email'] ?? ''), 'message' => (string) ($values['message'] ?? '')];
        $text = TemplateRenderer::render((string) ($form->settings['message'] ?? 'Hi! I just filled your form. {{message}}'), [...$vars, ...collect($values)->mapWithKeys(fn ($v, $k) => [$k => (string) $v])->all()]);

        return Inertia::location('https://wa.me/'.$form->settings['phone'].'?text='.rawurlencode(trim($text)));
    }
}
