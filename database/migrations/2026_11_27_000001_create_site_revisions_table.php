<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per "Publicar": a copy of the page (settings, theme, sections) as customers saw it
 * right after publishing. Only the last 20 of each site are kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->json('snapshot');
            $table->string('note', 255)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['site_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_revisions');
    }
};
