<?php

namespace App\Http\Controllers\Internal;

use App\Enums\WorkspaceRole;
use App\Events\NumberUpdated;
use App\Http\Controllers\Controller;
use App\Models\Message;
use App\Models\WaNumber;
use App\Notifications\NumberDisconnectedNotification;
use App\Support\Audit;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

/**
 * Signed callbacks from the engine (VerifyEngineSignature). Each event is applied inside the
 * number's own workspace, so tenant scoping holds for everything written here.
 */
class EngineEventController extends Controller
{
    public function __invoke(Request $request, CurrentWorkspace $current): JsonResponse
    {
        $data = $request->validate([
            'event' => ['required', 'string', 'in:qr,pairing_code,connected,disconnected,logged_out,message.incoming,message.status'],
            'number_id' => ['required', 'integer'],
            'data' => ['array'],
        ]);

        // The engine is not a workspace member: find the number across tenants, then act inside its workspace.
        $number = WaNumber::withoutGlobalScopes()->with('workspace')->find($data['number_id']);

        if (! $number || $number->trashed()) {
            return response()->json(['ignored' => true]);
        }

        $payload = $data['data'] ?? [];

        $current->runAs($number->workspace, fn () => match ($data['event']) {
            'qr' => $this->status($number, 'qr', ['qr' => (string) ($payload['qr'] ?? ''), 'expires_in' => (int) ($payload['expires_in'] ?? 20)]),
            'pairing_code' => $this->status($number, 'pairing', ['pairing_code' => (string) ($payload['code'] ?? ''), 'expires_in' => (int) ($payload['expires_in'] ?? 180)]),
            'connected' => $this->connected($number, $payload),
            'disconnected' => $this->disconnected($number, $payload),
            'logged_out' => $this->loggedOut($number, $payload),
            'message.incoming' => $this->incoming($number, $payload),
            'message.status' => $this->messageStatus($number, $payload),
        });

        return response()->json(['ok' => true]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function status(WaNumber $number, string $status, array $extra = [], array $attributes = []): void
    {
        $number->forceFill(['status' => $status, ...$attributes])->save();

        // Latest QR / pairing code also kept briefly, so a page that subscribes late still gets it.
        if (isset($extra['qr']) || isset($extra['pairing_code'])) {
            $ttl = max(5, (int) ($extra['expires_in'] ?? 20));
            Cache::put(self::linkingKey($number->id), [...$extra, 'expires_at' => now()->addSeconds($ttl)->toIso8601String()], $ttl);
        } elseif (in_array($status, ['connected', 'disconnected', 'logged_out'], true)) {
            Cache::forget(self::linkingKey($number->id));
        }

        broadcast(new NumberUpdated($number, $extra));
    }

    public static function linkingKey(int $numberId): string
    {
        return "wa-linking:{$numberId}";
    }

    private function connected(WaNumber $number, array $p): void
    {
        $phone = isset($p['phone']) ? preg_replace('/\D/', '', (string) $p['phone']) : null;

        $this->status($number, 'connected', [], [
            'phone' => $phone ?: $number->phone,
            'name' => $number->name ?: (isset($p['name']) ? mb_substr((string) $p['name'], 0, 100) : null),
            'connected_at' => now(),
            'last_seen_at' => now(),
            'last_error' => null,
        ]);

        Audit::log('number.connected', $number, ['phone' => $number->phone], actor: null, workspaceId: $number->workspace_id);
    }

    private function disconnected(WaNumber $number, array $p): void
    {
        $gaveUp = (bool) ($p['gave_up'] ?? false);
        $reason = mb_substr((string) ($p['reason'] ?? 'unknown'), 0, 100);

        $this->status($number, $gaveUp ? 'disconnected' : 'connecting', [], ['last_error' => $reason]);

        if ($gaveUp && ! in_array($reason, ['qr_timeout', 'pairing_timeout', 'admin_disconnect'], true)) {
            Audit::log('number.disconnected', $number, ['reason' => $reason], actor: null, workspaceId: $number->workspace_id);

            $admins = $number->workspace->users()
                ->wherePivotIn('role', [WorkspaceRole::Owner->value, WorkspaceRole::Admin->value])
                ->get();
            Notification::send($admins, new NumberDisconnectedNotification($number, $reason));
        }
    }

    private function loggedOut(WaNumber $number, array $p): void
    {
        $this->status($number, 'logged_out', [], ['last_error' => mb_substr((string) ($p['reason'] ?? 'logged_out'), 0, 100), 'connected_at' => null]);
        Audit::log('number.logged_out', $number, ['reason' => $p['reason'] ?? null], actor: null, workspaceId: $number->workspace_id);
    }

    private function incoming(WaNumber $number, array $p): void
    {
        if (empty($p['wa_message_id'])) {
            return;
        }

        Message::firstOrCreate(
            ['wa_number_id' => $number->id, 'wa_message_id' => (string) $p['wa_message_id']],
            [
                'direction' => 'in',
                'type' => mb_substr((string) ($p['type'] ?? 'text'), 0, 24),
                'body' => isset($p['body']) ? (string) $p['body'] : null,
                'remote_phone' => isset($p['from']) ? preg_replace('/\D/', '', (string) $p['from']) : null,
                'remote_name' => isset($p['push_name']) ? mb_substr((string) $p['push_name'], 0, 100) : null,
                'status' => 'received',
                'source' => 'incoming',
                'sent_at' => isset($p['timestamp']) ? Carbon::createFromTimestamp((int) $p['timestamp']) : now(),
            ],
        );

        $number->forceFill(['last_seen_at' => now()])->save();
    }

    private function messageStatus(WaNumber $number, array $p): void
    {
        $status = (string) ($p['status'] ?? '');
        $message = Message::where('wa_number_id', $number->id)->where('wa_message_id', (string) ($p['wa_message_id'] ?? ''))->first();

        if (! $message || ! in_array($status, ['sent', 'delivered', 'read', 'failed'], true)) {
            return;
        }

        // Statuses only move forward (read never goes back to delivered).
        $rank = ['queued' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3, 'failed' => 4];

        if (($rank[$status] ?? 0) <= ($rank[$message->status] ?? 0) && $status !== 'failed') {
            return;
        }

        $message->forceFill([
            'status' => $status,
            'delivered_at' => in_array($status, ['delivered', 'read'], true) ? ($message->delivered_at ?? now()) : $message->delivered_at,
            'read_at' => $status === 'read' ? now() : $message->read_at,
        ])->save();
    }
}
