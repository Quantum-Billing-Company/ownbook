<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Simple stats: how many people opened each post, counted on this server.
 *
 * posts.views_count   total opens of the post's page
 * post_view_days      opens per post per day (for "last 7 / 30 days" and the chart)
 * post_viewers        today's and yesterday's viewers as one-way hashes, only so one
 *                     person reloading a post counts once a day. The hash mixes in the
 *                     day and the app key, so it can't be followed from day to day, and
 *                     rows older than yesterday are deleted. No IP address is stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('posts', 'views_count')) {
            Schema::table('posts', function (Blueprint $table) {
                $table->unsignedInteger('views_count')->default(0);
            });
        }

        if (! Schema::hasTable('post_view_days')) {
            Schema::create('post_view_days', function (Blueprint $table) {
                $table->id();
                $table->foreignId('post_id')->constrained()->cascadeOnDelete();
                $table->date('day');
                $table->unsignedInteger('views')->default(0);
                $table->unique(['post_id', 'day']);
                $table->index('day');
            });
        }

        if (! Schema::hasTable('post_viewers')) {
            Schema::create('post_viewers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('post_id')->constrained()->cascadeOnDelete();
                $table->char('hash', 40)->unique();
                $table->date('day')->index();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('post_viewers');
        Schema::dropIfExists('post_view_days');
        if (Schema::hasColumn('posts', 'views_count')) {
            Schema::table('posts', function (Blueprint $table) {
                $table->dropColumn('views_count');
            });
        }
    }
};
