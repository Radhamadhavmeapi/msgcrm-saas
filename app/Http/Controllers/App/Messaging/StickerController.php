<?php

namespace App\Http\Controllers\App\Messaging;

use App\Http\Controllers\Controller;
use App\Models\Sticker;
use App\Services\WhatsAppEngine;
use App\Support\Audit;
use App\Support\Stickers\Stickers;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Live Chat sticker tray: recent, favourites, the library; make a sticker from a picture; tag / favourite / remove. */
class StickerController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $base = Sticker::with('media')->whereHas('media')->when($q !== '', fn ($w) => $w->where('tag', 'like', '%'.addcslashes($q, '%_\\').'%'));

        return response()->json([
            'recent' => (clone $base)->whereNotNull('last_used_at')->latest('last_used_at')->limit(24)->get()->map->toCard(),
            'favourites' => (clone $base)->where('favourite', true)->latest('id')->limit(100)->get()->map->toCard(),
            'library' => (clone $base)->latest('id')->limit(300)->get()->map->toCard(),
        ]);
    }

    public function store(Request $request, CurrentWorkspace $current, WhatsAppEngine $engine): JsonResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'max:'.Stickers::MAX_UPLOAD_KB],
            'tag' => ['nullable', 'string', 'max:40'],
        ]);
        $r = Stickers::make($current->get(), $request->file('file'), $data['tag'] ?? null, $request->user()->id, $engine);
        Audit::log('sticker.made', $r['sticker']);

        return response()->json([
            'sticker' => $r['sticker']->load('media')->toCard(),
            'note' => $r['note'] === 'animation_too_large' ? __('The animation was too large for a sticker, so it was saved as a still sticker.') : null,
        ], 201);
    }

    public function update(Request $request, int $sticker): JsonResponse
    {
        $s = Sticker::findOrFail($sticker);
        $s->fill($request->validate(['tag' => ['sometimes', 'nullable', 'string', 'max:40'], 'favourite' => ['sometimes', 'boolean']]))->save();

        return response()->json(['sticker' => $s->load('media')->toCard()]);
    }

    public function destroy(int $sticker): JsonResponse
    {
        $s = Sticker::findOrFail($sticker);
        Audit::log('sticker.removed', $s);
        $s->delete(); // the file stays in the media library (old messages still show it)

        return response()->json(['ok' => true]);
    }
}
