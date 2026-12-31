<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Pages can be HTML, and can be linked in the sidebar and footer as well as the header. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('pages', 'body_format')) {
            Schema::table('pages', fn (Blueprint $table) => $table->string('body_format', 20)->default('markdown'));
        }
        foreach (['show_in_sidebar', 'show_in_footer'] as $column) {
            if (! Schema::hasColumn('pages', $column)) {
                Schema::table('pages', fn (Blueprint $table) => $table->boolean($column)->default(false));
            }
        }
    }

    public function down(): void
    {
        Schema::table('pages', fn (Blueprint $table) => $table->dropColumn(['body_format', 'show_in_sidebar', 'show_in_footer']));
    }
};
