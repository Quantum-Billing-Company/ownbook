<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reactions (Like, Love, Care, Haha, Wow, Sad, Angry). Each row in likes gets its
 * reaction; rows from before are Likes. Posts keep a count per reaction so feed pages
 * need no extra queries.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('likes', 'reaction')) {
            Schema::table('likes', function (Blueprint $table) {
                $table->string('reaction', 16)->default('like')->after('fingerprint');
            });
        }

        if (! Schema::hasColumn('posts', 'reaction_counts')) {
            Schema::table('posts', function (Blueprint $table) {
                $table->text('reaction_counts')->nullable();
            });
        }

        // Existing likes become Like reactions.
        $postType = (new App\Models\Post)->getMorphClass();
        DB::table('likes')
            ->where('likeable_type', $postType)
            ->select('likeable_id', DB::raw('count(*) as total'))
            ->groupBy('likeable_id')
            ->orderBy('likeable_id')
            ->get()
            ->each(fn ($row) => DB::table('posts')->where('id', $row->likeable_id)
                ->update(['reaction_counts' => json_encode(['like' => (int) $row->total])]));
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn('reaction_counts');
        });
        Schema::table('likes', function (Blueprint $table) {
            $table->dropColumn('reaction');
        });
    }
};
