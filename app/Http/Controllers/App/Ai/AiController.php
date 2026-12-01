<?php

namespace App\Http\Controllers\App\Ai;

use App\Http\Controllers\Controller;
use App\Jobs\IngestKnowledge;
use App\Models\Contact;
use App\Models\KnowledgeChunk;
use App\Models\KnowledgeSource;
use App\Support\Ai\Ai;
use App\Support\Ai\AiException;
use App\Support\Audit;
use App\Support\Flows\SafeHttp;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** AI hub: knowledge base, usage, playground; writing assistant and summaries for the app. */
class AiController extends Controller
{
    public function __construct(private readonly Ai $ai) {}

    public function index(Request $request, CurrentWorkspace $current): Response
    {
        $ws = $current->get();

        return Inertia::render('ai/index', [
            'status' => ['configured' => $this->ai->configured(), 'plan' => $this->ai->planAllows($ws), 'provider' => $this->ai->provider(), 'reason' => $this->ai->unavailableReason($ws)],
            'usage' => $this->ai->usage($ws),
            'byPurpose' => DB::table('ai_usage')->where('workspace_id', $ws->id)->where('created_at', '>=', now()->startOfMonth())
                ->selectRaw('purpose, count(*) as calls, sum(input_tokens + output_tokens) as tokens')->groupBy('purpose')->get(),
            'sources' => KnowledgeSource::latest('id')->get(['id', 'name', 'type', 'status', 'error', 'chunks', 'characters', 'created_at']),
            'canManage' => $request->user()->can('update', $ws),
        ]);
    }

    public function storeSource(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $data = $request->validate([
            'type' => ['required', Rule::in(['file', 'url', 'text'])],
            'file' => ['required_if:type,file', 'nullable', 'file', 'max:20480', 'extensions:pdf,docx,txt,md,csv'],
            'url' => ['required_if:type,url', 'nullable', 'url:http,https', 'max:500'],
            'name' => ['nullable', 'string', 'max:191'],
            'text' => ['required_if:type,text', 'nullable', 'string', 'max:200000'],
        ]);

        if (KnowledgeSource::count() >= 200) {
            throw ValidationException::withMessages(['type' => __('A workspace can have up to 200 knowledge sources.')]);
        }

        if ($data['type'] === 'url' && ! SafeHttp::allowed($data['url'])) {
            throw ValidationException::withMessages(['url' => __('Only public web addresses can be added.')]);
        }

        $location = match ($data['type']) {
            'file' => $request->file('file')->storeAs('knowledge/'.$current->id(), Str::uuid().'.'.strtolower($request->file('file')->getClientOriginalExtension()), 'local'),
            'text' => tap('knowledge/'.$current->id().'/'.Str::uuid().'.txt', fn ($p) => Storage::disk('local')->put($p, $data['text'])),
            default => $data['url'],
        };
        $name = $data['name'] ?? match ($data['type']) {
            'file' => $request->file('file')->getClientOriginalName(),
            'url' => $data['url'],
            default => Str::limit(trim($data['text']), 60),
        };

        $src = KnowledgeSource::create(['name' => mb_substr($name, 0, 191), 'type' => $data['type'], 'location' => $location, 'status' => 'pending']);
        IngestKnowledge::dispatch($src->id);
        Audit::log('ai.knowledge_added', $src, ['type' => $src->type]);

        return back()->with('success', __('Added. Reading the content in the background…'));
    }

    public function retrySource(CurrentWorkspace $current, int $source): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $src = KnowledgeSource::findOrFail($source);
        $src->forceFill(['status' => 'pending', 'error' => null])->save();
        IngestKnowledge::dispatch($src->id);

        return back();
    }

    public function destroySource(CurrentWorkspace $current, int $source): RedirectResponse
    {
        $this->authorize('update', $current->get());
        $src = KnowledgeSource::findOrFail($source);
        KnowledgeChunk::where('knowledge_source_id', $src->id)->delete();
        if ($src->type !== 'url' && $src->location) {
            Storage::disk('local')->delete($src->location);
        }
        $src->delete();
        Audit::log('ai.knowledge_deleted', $src, ['name' => $src->name]);

        return back()->with('success', __('Source removed.'));
    }

    /** Playground: how would the AI auto-reply answer this? */
    public function test(Request $request, CurrentWorkspace $current): JsonResponse
    {
        $data = $request->validate(['question' => ['required', 'string', 'max:1000'], 'instructions' => ['nullable', 'string', 'max:3000']]);

        return $this->json(fn () => $this->ai->answer($current->get(), $data['question'], [], ['instructions' => $data['instructions'] ?? null]) + ['sources' => $this->ai->retrieve($current->get(), $data['question'], 3)]);
    }

    public function assist(Request $request, CurrentWorkspace $current): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['improve', 'shorten', 'translate', 'hinglish', 'friendly', 'formal', 'fix'])],
            'text' => ['required', 'string', 'max:4000'],
            'language' => ['nullable', 'string', 'max:40'],
        ]);

        return $this->json(fn () => ['text' => $this->ai->assist($current->get(), $data['action'], $data['text'], $data['language'] ?? null)]);
    }

    public function summary(CurrentWorkspace $current, int $contact): JsonResponse
    {
        $row = Contact::findOrFail($contact);

        return $this->json(fn () => ['summary' => $this->ai->summarize($current->get(), $row)]);
    }

    private function json(callable $fn): JsonResponse
    {
        try {
            return response()->json($fn());
        } catch (AiException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
