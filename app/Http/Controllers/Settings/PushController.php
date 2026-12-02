<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\PushSubscription;
use App\Support\Push\ChatAlerts;
use App\Support\Push\WebPushSender;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Browser push subscriptions and the user's Live Chat alert settings. */
class PushController extends Controller
{
    public function subscribe(Request $request): JsonResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'url:https', 'max:2000'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
        ]);
        abort_unless(WebPushSender::configured(), 422, __('Push notifications are not set up on this platform yet.'));

        PushSubscription::updateOrCreate(['endpoint_hash' => hash('sha256', $data['endpoint'])], [
            'user_id' => $request->user()->id,
            'endpoint' => $data['endpoint'],
            'public_key' => $data['keys']['p256dh'],
            'auth_token' => $data['keys']['auth'],
            'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
        ]);

        return response()->json(['ok' => true]);
    }

    public function unsubscribe(Request $request): JsonResponse
    {
        $endpoint = (string) $request->validate(['endpoint' => ['required', 'string', 'max:2000']])['endpoint'];
        PushSubscription::where('user_id', $request->user()->id)->where('endpoint_hash', hash('sha256', $endpoint))->delete();

        return response()->json(['ok' => true]);
    }

    public function alerts(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'scope' => ['required', Rule::in(ChatAlerts::SCOPES)],
            'sound' => ['required', 'boolean'],
            'sound_name' => ['required', Rule::in(ChatAlerts::SOUNDS)],
            'push' => ['required', 'boolean'],
        ]);
        $request->user()->forceFill(['chat_alerts' => $data])->save();

        return back()->with('success', __('Live Chat alerts saved.'));
    }

    /** Send a test notification to this user's browsers. */
    public function test(Request $request, WebPushSender $sender): JsonResponse
    {
        $subs = PushSubscription::where('user_id', $request->user()->id)->get();
        $sent = $sender->send($subs, ['title' => __('Notifications are on'), 'body' => __('New Live Chat messages will show up like this.'), 'url' => '/live-chat', 'tag' => 'test']);

        return response()->json(['sent' => $sent, 'devices' => $subs->count()]);
    }
}
