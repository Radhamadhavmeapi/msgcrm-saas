<?php

use App\Support\Gallery\GallerySync;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Template + flow gallery (platform-wide, managed in Admin -> Gallery). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gallery_items', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 16); // template | flow
            $t->string('slug', 80)->unique();
            $t->string('industry', 32)->default('all');
            $t->string('category', 32)->default('welcome');
            $t->string('title', 120);
            $t->string('description', 300)->nullable();
            $t->string('type', 16); // message template type, or "flow"
            $t->string('media_type', 16)->nullable(); // image | video | document placeholder
            $t->string('format', 16)->default('message'); // message | media | poll
            $t->json('content'); // {en: {body, payload}, hi: …, hinglish: …} or {en: {trigger, graph}, hi: …}
            $t->json('variables')->nullable();
            $t->boolean('is_active')->default(true);
            $t->boolean('is_builtin')->default(false);
            $t->unsignedInteger('sort')->default(0);
            $t->unsignedInteger('uses')->default(0);
            $t->timestamps();
            $t->index(['kind', 'is_active', 'industry']);
        });

        GallerySync::run();
    }

    public function down(): void
    {
        Schema::dropIfExists('gallery_items');
    }
};
