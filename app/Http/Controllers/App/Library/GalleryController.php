<?php

namespace App\Http\Controllers\App\Library;

use App\Http\Controllers\App\Automation\FlowController;
use App\Http\Controllers\Controller;
use App\Models\Flow;
use App\Models\GalleryItem;
use App\Models\MessageTemplate;
use App\Support\Audit;
use App\Support\Flows\FlowTemplates;
use App\Support\Gallery\GalleryCatalog;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Template gallery + flow gallery: browse ready-made content and copy it into the workspace. */
class GalleryController extends Controller
{
    public function index(Request $request, CurrentWorkspace $current): Response
    {
        $tab = $request->query('tab') === 'flows' ? 'flows' : 'templates';

        return Inertia::render('templates/gallery', [
            'tab' => $tab,
            // The whole active catalog (~80 items): search and filters run in the browser.
            'items' => GalleryItem::where('kind', $tab === 'flows' ? 'flow' : 'template')->where('is_active', true)
                ->orderBy('sort')->orderBy('id')->get()->map(fn (GalleryItem $i) => $i->toCard()),
            'industries' => GalleryCatalog::INDUSTRIES,
            'categories' => GalleryCatalog::CATEGORIES,
            'languages' => GalleryCatalog::LANGS,
            'defaultLang' => app()->getLocale() === 'hi' ? 'hi' : 'en',
            'canManage' => $request->user()->can('update', $current->get()),
            'flowsAllowed' => FlowController::planAllows($current),
        ]);
    }

    /** "Use template": copies it to My templates (media templates open the editor to pick the file first). */
    public function useTemplate(Request $request, CurrentWorkspace $current, GalleryItem $item): RedirectResponse
    {
        abort_unless($item->kind === 'template' && $item->is_active, 404);
        $lang = $this->lang($request, $item);

        if ($item->media_type) {
            return redirect()->route('templates.create', ['gallery' => $item->id, 'lang' => $lang]);
        }

        $c = $item->in($lang);
        $template = MessageTemplate::create([
            'name' => $this->name($item, $lang),
            'type' => $item->type,
            'body' => $c['body'] ?? null,
            'payload' => $c['payload'] ?? null,
            'created_by' => $request->user()->id,
        ]);
        $item->increment('uses');
        Audit::log('template.created', $template, ['gallery' => $item->slug, 'lang' => $lang]);
        $this->toast(__('Added to your templates. Edit it to make it yours.'));

        return redirect()->route('templates.edit', $template->id);
    }

    /** "Use flow": creates a draft flow from the gallery graph. */
    public function useFlow(Request $request, CurrentWorkspace $current, GalleryItem $item): RedirectResponse
    {
        abort_unless($item->kind === 'flow' && $item->is_active, 404);
        abort_unless(FlowController::planAllows($current), 403, __('Your plan does not include the flow builder.'));
        $max = $current->get()->limit('max_flows');
        if ($max !== null && Flow::count() >= $max) {
            throw ValidationException::withMessages(['flow' => __('Your plan allows :max flows.', ['max' => $max])]);
        }
        $lang = $this->lang($request, $item);
        $c = $item->in($lang);

        $flow = Flow::create([
            'name' => $this->name($item, $lang),
            'status' => 'draft',
            'trigger' => $c['trigger'] ?? ['type' => 'keyword', 'match' => 'contains', 'keywords' => []],
            'graph' => $c['graph'] ?? FlowTemplates::blank(),
            'created_by' => $request->user()->id,
        ]);
        $item->increment('uses');
        Audit::log('flow.created', $flow, ['gallery' => $item->slug, 'lang' => $lang]);
        $this->toast(__('Flow created as a draft. Review the texts, then publish.'));

        return redirect()->route('flows.edit', $flow->id);
    }

    private function lang(Request $request, GalleryItem $item): string
    {
        $request->validate(['lang' => ['nullable', Rule::in(array_keys(GalleryCatalog::LANGS))]]);
        $lang = (string) $request->input('lang', 'en');

        return in_array($lang, $item->languages(), true) ? $lang : ($item->languages()[0] ?? 'en');
    }

    private function name(GalleryItem $item, string $lang): string
    {
        $suffix = $lang === 'en' ? '' : ' ('.GalleryCatalog::LANGS[$lang].')';

        return mb_substr(__($item->title).$suffix, 0, 120);
    }
}
