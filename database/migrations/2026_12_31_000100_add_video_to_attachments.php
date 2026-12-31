<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Uploaded videos: the still picture shown before playing, and the length in seconds. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('attachments', 'poster_path')) {
            Schema::table('attachments', function (Blueprint $table) {
                $table->string('poster_path')->nullable();
            });
        }
        if (! Schema::hasColumn('attachments', 'duration')) {
            Schema::table('attachments', function (Blueprint $table) {
                $table->unsignedInteger('duration')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('attachments', function (Blueprint $table) {
            $table->dropColumn(['poster_path', 'duration']);
        });
    }
};
