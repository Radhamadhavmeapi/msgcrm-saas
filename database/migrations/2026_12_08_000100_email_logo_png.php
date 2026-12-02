<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reseller_brandings', function (Blueprint $table) {
            // PNG copy of an SVG/WebP logo, generated on upload, for emails and PDFs.
            $table->string('logo_png_path')->nullable()->after('logo_path');
        });
    }

    public function down(): void
    {
        Schema::table('reseller_brandings', fn (Blueprint $table) => $table->dropColumn('logo_png_path'));
    }
};
