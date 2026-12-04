<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Live Chat (WhatsApp Web-style): pinned / muted chats; starred, hidden ("delete for me") and reacted-to messages. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $t) {
            $t->timestamp('pinned_at')->nullable();
            $t->timestamp('muted_until')->nullable();
        });
        Schema::table('messages', function (Blueprint $t) {
            $t->timestamp('starred_at')->nullable();
            $t->timestamp('hidden_at')->nullable(); // "delete for me": hidden in Live Chat, still in exports and the database
            $t->json('reactions')->nullable();       // {"me": "👍", "them": "❤️"}
            $t->json('meta')->nullable();            // location {lat,lng,name,address} / contact card {name,phone}
        });
    }

    public function down(): void
    {
        Schema::table('messages', fn (Blueprint $t) => $t->dropColumn(['starred_at', 'hidden_at', 'reactions', 'meta']));
        Schema::table('conversations', fn (Blueprint $t) => $t->dropColumn(['pinned_at', 'muted_until']));
    }
};
