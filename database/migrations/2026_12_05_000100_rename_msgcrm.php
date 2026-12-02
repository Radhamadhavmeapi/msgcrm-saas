<?php

use App\Support\Settings\Settings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The product name is written "MsgCRM": fix stored names that still say "MsgCrm". */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('settings')->whereIn('key', ['general.platform_name', 'mail.from_name'])->where('is_encrypted', false)->get() as $row) {
            $value = json_decode((string) $row->value, true);
            $value = is_string($value) ? $value : (string) $row->value;
            if (str_contains($value, 'MsgCrm')) {
                $new = str_replace('MsgCrm', 'MsgCRM', $value);
                DB::table('settings')->where('id', $row->id)->update(['value' => json_validate((string) $row->value) ? json_encode($new) : $new]);
            }
        }
        Settings::flush();
    }

    public function down(): void
    {
        // Name change only.
    }
};
