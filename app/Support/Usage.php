<?php

namespace App\Support;

use App\Models\Contact;
use App\Models\Message;
use App\Models\WaNumber;
use App\Models\Workspace;

/**
 * Usage counters shown in the sidebar and enforced against plan limits.
 */
class Usage
{
    /**
     * @return array{numbers: int, messages: int, contacts: int}
     */
    public static function for(Workspace $workspace): array
    {
        return [
            'numbers' => WaNumber::withoutGlobalScopes()->where('workspace_id', $workspace->id)->whereNull('deleted_at')->count(),
            'messages' => Message::withoutGlobalScopes()
                ->where('workspace_id', $workspace->id)
                ->where('direction', 'out')
                ->where('created_at', '>=', now()->startOfMonth())
                ->count(),
            'contacts' => Contact::withoutGlobalScopes()->where('workspace_id', $workspace->id)->whereNull('deleted_at')->count(),
        ];
    }
}
