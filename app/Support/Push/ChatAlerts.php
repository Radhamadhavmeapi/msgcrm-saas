<?php

namespace App\Support\Push;

use App\Models\User;

/**
 * Per-user Live Chat alert settings:
 *  scope   all | assigned (chats assigned to me) | mentions (only @mentions in internal notes)
 *  sound   on/off + one of SOUNDS (played in the open app)
 *  push    Web Push to this user's subscribed browsers (background tabs, installed app)
 * Mentions always alert, whatever the scope.
 */
class ChatAlerts
{
    public const SCOPES = ['all', 'assigned', 'mentions'];

    public const SOUNDS = ['chime', 'pop', 'ding', 'bell'];

    public const DEFAULTS = ['scope' => 'all', 'sound' => true, 'sound_name' => 'chime', 'push' => true];

    /** @return array{scope: string, sound: bool, sound_name: string, push: bool} */
    public static function for(User $user): array
    {
        $s = [...self::DEFAULTS, ...($user->chat_alerts ?? [])];

        return [
            'scope' => in_array($s['scope'], self::SCOPES, true) ? $s['scope'] : 'all',
            'sound' => (bool) $s['sound'],
            'sound_name' => in_array($s['sound_name'], self::SOUNDS, true) ? $s['sound_name'] : 'chime',
            'push' => (bool) $s['push'],
        ];
    }

    /** Does a new incoming message in a chat assigned to $assigneeId alert $user? */
    public static function wantsIncoming(User $user, ?int $assigneeId): bool
    {
        return match (self::for($user)['scope']) {
            'all' => true,
            'assigned' => $assigneeId === $user->id,
            default => false,
        };
    }
}
