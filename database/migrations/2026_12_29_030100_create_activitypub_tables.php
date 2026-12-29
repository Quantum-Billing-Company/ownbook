<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ActivityPub (Mastodon, Threads and other fediverse apps): the people who follow
 * the site, the deliveries waiting to go out, and when each post was sent to them.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ap_followers')) {
            Schema::create('ap_followers', function (Blueprint $table) {
                $table->id();
                // Actor addresses can be long; the unique index is on their SHA-256.
                $table->char('actor_hash', 64)->unique();
                $table->text('actor');
                $table->text('inbox');
                $table->text('shared_inbox')->nullable();
                $table->string('username', 191)->nullable();
                $table->string('domain', 191);
                $table->string('name', 191)->nullable();
                $table->text('url')->nullable();
                $table->text('avatar')->nullable();
                $table->text('follow_id')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ap_deliveries')) {
            Schema::create('ap_deliveries', function (Blueprint $table) {
                $table->id();
                $table->text('inbox');
                $table->longText('activity');
                $table->unsignedSmallInteger('attempts')->default(0);
                $table->timestamp('next_attempt_at')->nullable()->index();
                $table->string('last_error', 191)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasColumn('posts', 'federated_at')) {
            Schema::table('posts', function (Blueprint $table) {
                $table->timestamp('federated_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ap_deliveries');
        Schema::dropIfExists('ap_followers');
        if (Schema::hasColumn('posts', 'federated_at')) {
            Schema::table('posts', function (Blueprint $table) {
                $table->dropColumn('federated_at');
            });
        }
    }
};
