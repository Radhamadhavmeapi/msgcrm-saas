<?php

use App\Models\Plan;
use Illuminate\Database\Migrations\Migration;

/** New plan feature "crm_pipeline": existing plans get it, so no customer loses access on upgrade. */
return new class extends Migration
{
    public function up(): void
    {
        Plan::query()->each(function (Plan $p) {
            $features = $p->features ?? [];
            if (! in_array('crm_pipeline', $features, true)) {
                $p->forceFill(['features' => [...$features, 'crm_pipeline']])->save();
            }
        });
    }

    public function down(): void
    {
        Plan::query()->each(fn (Plan $p) => $p->forceFill(['features' => array_values(array_diff($p->features ?? [], ['crm_pipeline']))])->save());
    }
};
