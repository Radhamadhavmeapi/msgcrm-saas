<?php

use App\Support\Team\LiveChannels;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (string) $user->id === (string) $id;
});

// Live updates for a workspace (number status, QR codes while linking, every chat): members with full access only.
Broadcast::channel('workspace.{workspaceId}', function ($user, int $workspaceId) {
    $ws = $user->workspaces()->whereKey($workspaceId)->first();

    return $ws !== null && LiveChannels::isFull($ws, $user);
});

// Agents limited to some numbers (or with masked numbers): only their numbers' chats.
Broadcast::channel('workspace.{workspaceId}.member.{userId}', function ($user, int $workspaceId, int $userId) {
    return $user->id === $userId && $user->workspaces()->whereKey($workspaceId)->exists();
});
