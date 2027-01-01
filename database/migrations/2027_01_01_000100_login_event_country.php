<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Country of each sign-in (offline DB-IP lookup, App\Support\Security\GeoIp), for the "admin sign-in from a new country" alert.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('login_events', function (Blueprint $t) {
            $t->char('country', 2)->nullable()->after('location');
        });
    }

    public function down(): void
    {
        Schema::table('login_events', function (Blueprint $t) {
            $t->dropColumn('country');
        });
    }
};
