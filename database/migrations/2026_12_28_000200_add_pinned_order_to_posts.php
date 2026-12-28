<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Posts the owner pins to the sidebar. pinned_order is the place in the list (1 is the
 * top); empty means not pinned.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('posts', 'pinned_order')) {
            return;
        }

        Schema::table('posts', function (Blueprint $table) {
            $table->unsignedInteger('pinned_order')->nullable()->after('status');
            $table->index('pinned_order');
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropIndex(['pinned_order']);
            $table->dropColumn('pinned_order');
        });
    }
};
