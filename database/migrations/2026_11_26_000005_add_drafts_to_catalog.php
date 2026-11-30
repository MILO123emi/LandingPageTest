<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Products and categories follow the "nothing shows until Publicar" rule: the columns keep
 * what customers see, `draft` holds pending changes of published rows, `draft_deleted`
 * marks a pending removal and `published_at` stays null until a new row is published.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['categories', 'products'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->json('draft')->nullable();
                $table->boolean('draft_deleted')->default(false);
                $table->timestamp('published_at')->nullable();
            });

            // Everything that exists today is already live.
            DB::table($table)->update(['published_at' => now()]);
        }
    }

    public function down(): void
    {
        foreach (['categories', 'products'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn(['draft', 'draft_deleted', 'published_at']);
            });
        }
    }
};
