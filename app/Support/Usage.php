<?php

namespace App\Support;

use App\Models\Workspace;

/**
 * Usage counters shown in the sidebar and enforced against plan limits.
 */
class Usage
{
    /**
     * @return array{numbers: int, messages: int}
     */
    public static function for(Workspace $workspace): array
    {
        return [
            'numbers' => 0,
            'messages' => 0,
        ];
    }
}
