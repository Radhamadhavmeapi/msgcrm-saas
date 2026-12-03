<?php

use App\Support\Settings\Settings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Webhooks are signed with the neutral X-Webhook-Signature header. Endpoints that already exist also keep
        // getting the old X-MsgCRM-Signature header so receivers written for it keep working.
        Schema::table('webhook_endpoints', function (Blueprint $t) {
            $t->boolean('legacy_signature_header')->default(false)->after('secret');
        });
        DB::table('webhook_endpoints')->update(['legacy_signature_header' => true]);

        // Meta Graph API: v26.0 is the default now; move a saved v24.0 (the old default) along.
        DB::table('settings')->where('key', 'marketing.capi_version')->where('value', 'v24.0')->update(['value' => 'v26.0']);
        rescue(fn () => Settings::flush(), null, false);
    }

    public function down(): void
    {
        Schema::table('webhook_endpoints', fn (Blueprint $t) => $t->dropColumn('legacy_signature_header'));
    }
};
