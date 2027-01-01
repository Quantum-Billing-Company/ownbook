<?php

use App\Support\ContentHash;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * posts.content_hash: a fingerprint of each post's own words (App\Support\ContentHash),
 * so the browser extension's import can tell that a post is already on the site even
 * when Facebook shows it under another address, or when the owner wrote it here first.
 * Existing posts get theirs now.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('posts', 'content_hash')) {
            Schema::table('posts', function (Blueprint $table) {
                $table->char('content_hash', 40)->nullable()->index();
            });
        }

        DB::table('posts')->whereNull('content_hash')->orderBy('id')->chunkById(200, function ($rows) {
            foreach ($rows as $row) {
                $text = $row->body_format === 'html' ? \App\Support\RichText::toText((string) $row->body) : (string) $row->body;
                $hash = ContentHash::of($text);
                if ($hash !== null) {
                    DB::table('posts')->where('id', $row->id)->update(['content_hash' => $hash]);
                }
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('posts', 'content_hash')) {
            Schema::table('posts', function (Blueprint $table) {
                $table->dropIndex(['content_hash']);
                $table->dropColumn('content_hash');
            });
        }
    }
};
