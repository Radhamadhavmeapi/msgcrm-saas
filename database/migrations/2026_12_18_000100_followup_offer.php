<?php

use App\Support\Settings\Settings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Follow-ups: "Current offer" + limited-time offer templates (docs/FOLLOWUPS.md).
 *  - coupons: one use per workspace, and new (never-paid) customers only;
 *  - followup_messages.template: which template a message used (stage stays the person's stage);
 *  - the MSGCRM20 coupon (20% off the first Starter / Premium payment, until 31 Dec 2026 23:59 IST) and the
 *    Current offer pointing at it. Existing coupons, settings and edited templates are never overwritten.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coupons', function (Blueprint $t) {
            $t->boolean('once_per_workspace')->default(false)->after('used');
            $t->boolean('new_customers_only')->default(false)->after('once_per_workspace');
        });
        Schema::table('followup_messages', function (Blueprint $t) {
            $t->string('template', 40)->nullable()->after('stage');
        });

        $plans = DB::table('plans')->whereNull('reseller_id')->where(fn ($q) => $q->where('name', 'like', 'Starter%')->orWhere('name', 'like', 'Premium%'))->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($plans === []) {
            return; // a fresh database (tests): no Starter / Premium plan to restrict the coupon to
        }
        $now = now();
        $ends = Carbon::parse('2026-12-31 23:59:59', 'Asia/Kolkata')->utc();
        if (! DB::table('coupons')->whereNull('reseller_id')->where('code', 'MSGCRM20')->exists()) {
            DB::table('coupons')->insert(['reseller_id' => null, 'code' => 'MSGCRM20', 'type' => 'percent', 'value' => 20, 'plan_ids' => json_encode($plans),
                'max_uses' => null, 'used' => 0, 'once_per_workspace' => true, 'new_customers_only' => true, 'valid_until' => $ends, 'is_active' => true,
                'created_at' => $now, 'updated_at' => $now]);
        }
        $offer = ['followups.offer_enabled' => '1', 'followups.offer_text' => '20% off your first month', 'followups.offer_coupon' => 'MSGCRM20', 'followups.offer_ends_at' => $ends->toIso8601String()];
        if (! DB::table('settings')->whereIn('key', array_keys($offer))->exists()) {
            foreach ($offer as $key => $value) {
                DB::table('settings')->insert(['key' => $key, 'value' => $value, 'is_encrypted' => false, 'created_at' => $now, 'updated_at' => $now]);
            }
            Settings::flush();
        }
    }

    public function down(): void
    {
        Schema::table('followup_messages', fn (Blueprint $t) => $t->dropColumn('template'));
        Schema::table('coupons', fn (Blueprint $t) => $t->dropColumn(['once_per_workspace', 'new_customers_only']));
    }
};
