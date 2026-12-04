<?php

use App\Support\Inbox\Inbox;
use Illuminate\Database\Migrations\Migration;

/**
 * Outgoing messages to people who had not written first (follow-ups, quick sends, API, campaigns) never got a chat, so
 * they were missing from Live Chat. Inbox::outgoing() now always creates it; this gives the earlier ones theirs.
 * Idempotent (no duplicates); data only, nothing to roll back.
 */
return new class extends Migration
{
    public function up(): void
    {
        $n = Inbox::backfillOutgoing();
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            echo "  Live Chat backfill: {$n['conversations']} chats created, {$n['linked']} messages linked to contacts\n";
        }
    }

    public function down(): void {}
};
