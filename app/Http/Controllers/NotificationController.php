<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $notifications = $request->user()->notifications()->latest()->limit(20)->get()
            ->map(fn ($n) => [
                'id' => $n->id,
                'title' => $n->data['title'] ?? '',
                'body' => $n->data['body'] ?? '',
                'url' => $n->data['url'] ?? null,
                'read' => $n->read_at !== null,
                'created_at' => $n->created_at?->toIso8601String(),
            ]);

        return response()->json(['notifications' => $notifications]);
    }

    public function markAllRead(Request $request): RedirectResponse|JsonResponse
    {
        $request->user()->unreadNotifications->markAsRead();

        return $this->done($request);
    }

    public function read(Request $request, string $id): RedirectResponse|JsonResponse
    {
        $request->user()->notifications()->whereKey($id)->update(['read_at' => now()]);

        return $this->done($request);
    }

    /** Deletes only this user's own copy: other users and future notices are not affected. */
    public function destroy(Request $request, string $id): RedirectResponse|JsonResponse
    {
        $request->user()->notifications()->whereKey($id)->delete();

        return $this->done($request);
    }

    public function clear(Request $request): RedirectResponse|JsonResponse
    {
        $request->user()->notifications()->delete();

        return $this->done($request);
    }

    private function done(Request $request): RedirectResponse|JsonResponse
    {
        return $request->wantsJson() && ! $request->header('X-Inertia')
            ? response()->json(['unread' => $request->user()->unreadNotifications()->count()])
            : back();
    }
}
