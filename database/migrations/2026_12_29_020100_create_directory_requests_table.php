<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Requests from other Ownbook sites to join or leave the Ownbook Reader list (used on the directory hub only). */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('directory_requests')) {
            return;
        }

        Schema::create('directory_requests', function (Blueprint $table) {
            $table->id();
            $table->string('site_url', 191)->unique();
            $table->string('feed_url', 200);
            $table->string('action', 10);
            $table->string('title', 191);
            $table->string('description', 255)->default('');
            $table->string('version', 30)->default('');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('directory_requests');
    }
};
