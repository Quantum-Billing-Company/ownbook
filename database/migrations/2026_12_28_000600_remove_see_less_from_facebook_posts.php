<?php

use App\Support\FacebookText;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Posts copied from Facebook before the import cleaned them can end in Facebook's
 * "See less" button label. Remove it; dates, addresses and the rest of the text stay.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('posts')
            ->select('id', 'body')
            ->where('source_url', 'like', '%facebook.com%')
            ->where('body', 'like', '%See less%')
            ->chunkById(100, function ($posts) {
                foreach ($posts as $post) {
                    $clean = FacebookText::clean($post->body);
                    if ($clean !== $post->body) {
                        $clean = rtrim($clean);
                        DB::table('posts')->where('id', $post->id)->update(['body' => $clean === '' ? null : $clean]);
                    }
                }
            });
    }

    public function down(): void
    {
        // The label was never part of the posts.
    }
};
