<?php

namespace App\Http\Controllers;

use App\Models\Export;
use App\Support\Exports\Exports;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** My exports: background files (24 h) and their downloads. */
class ExportController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('exports/index', [
            'exports' => Export::where('user_id', $request->user()->id)->latest('id')->limit(50)->get()->map(fn (Export $e) => $e->toCard()),
        ]);
    }

    public function download(Request $request, Export $export): HttpResponse|RedirectResponse
    {
        abort_unless($export->user_id === $request->user()->id, 404);
        if (! $export->downloadable()) {
            $this->toast($export->status === 'failed' ? __('This export failed: :error', ['error' => $export->error]) : ($export->status === 'done' ? __('This download link has expired. Please export again.') : __('Your export is still being prepared.')), 'error');

            return redirect('/exports');
        }

        return \Illuminate\Support\Facades\Storage::disk('local')->download($export->file_path, $export->file_name);
    }

    /** Shared by every export button: a download now, or "we'll notify you" for big ones. */
    public static function respond(Request $request, string $kind, array $params): HttpResponse|RedirectResponse
    {
        $result = Exports::start($request->user(), $kind, (string) $request->query('format', ''), $params, $request->boolean('background'));
        if ($result instanceof Export) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('Preparing your export. We will notify you (bell) when it is ready; the link works for 24 hours.')]);

            return back(fallback: '/exports');
        }

        return $result;
    }
}
