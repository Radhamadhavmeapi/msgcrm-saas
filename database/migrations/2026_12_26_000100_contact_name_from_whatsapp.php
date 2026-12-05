<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * name_from_wa: the contact's name is only the WhatsApp name it was auto-created with (nobody saved it).
 * Live Chat then shows the number in bold and "~ WhatsApp name" below, like WhatsApp. Any save/rename clears it.
 * Backfill (conservative): auto-created contacts whose name still equals a WhatsApp name we received and
 * that were never edited by a user (no contact.updated audit touching the name).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $t) {
            $t->boolean('name_from_wa')->default(false);
        });

        DB::table('contacts')->where('source', 'whatsapp')->whereNotNull('name')->whereNull('deleted_at')->orderBy('id')
            ->chunkById(500, function ($rows) {
                foreach ($rows as $c) {
                    $fromWa = $c->name === $c->wa_name
                        || DB::table('conversations')->where('workspace_id', $c->workspace_id)->where('phone', $c->phone)->where('name', $c->name)->exists()
                        || DB::table('messages')->where('contact_id', $c->id)->where('remote_name', $c->name)->exists();
                    $edited = DB::table('audit_logs')->where('action', 'contact.updated')->where('subject_type', 'Contact')->where('subject_id', $c->id)
                        ->where('metadata', 'like', '%"name"%')->exists();
                    if ($fromWa && ! $edited) {
                        DB::table('contacts')->where('id', $c->id)->update(['name_from_wa' => true]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $t) {
            $t->dropColumn('name_from_wa');
        });
    }
};
