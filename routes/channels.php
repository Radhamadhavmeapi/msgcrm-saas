<?php

use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (string) $user->id === (string) $id;
});

// Live updates for a workspace (number status, QR codes while linking): members only.
Broadcast::channel('workspace.{workspaceId}', function ($user, int $workspaceId) {
    return $user->workspaces()->whereKey($workspaceId)->exists();
});
