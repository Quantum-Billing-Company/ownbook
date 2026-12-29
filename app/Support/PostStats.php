<?php

namespace App\Support;

use App\Models\Post;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Simple stats: views and reactions per post, counted on this server only.
 *
 * A view is one person opening a post's page, counted once a day. Nothing is sent to
 * anyone else, no cookie is set and no IP address is kept: the only trace is a one-way
 * hash of (day, post, IP, browser) mixed with the app key, deleted after a day.
 * Search engines, link preview fetchers, feed readers, scripts and the owner's own
 * visits are not counted.
 */
class PostStats
{
    /** Periods the dashboard and the owner tool offer, in days (0 = all time). */
    public const PERIODS = [7, 30, 365, 0];

    public const SORTS = ['views', 'reactions', 'comments', 'recent'];

    /** Words that only appear in the browser name of programs, not of people's browsers. */
    private const BOT_PATTERN = '~bot|crawl|spider|slurp|scrap|fetch|preview|externalhit|facebookcatalog|meta-external|embedly|vkshare|redditbot|applebot|bingpreview|yandex|baidu|sogou|duckduck|semrush|ahrefs|mj12|dotbot|petal|bytespider|gptbot|chatgpt|oai-search|claude|anthropic|perplexity|ccbot|cohere|amazonbot|google-extended|googleother|mediapartners|adsbot|feedfetcher|feed|rss|lighthouse|pagespeed|gtmetrix|pingdom|uptime|monitor|statuscake|headless|phantom|puppeteer|playwright|selenium|wkhtml|curl|wget|python|httpclient|http-client|okhttp|go-http|java/|axios|node-fetch|undici|guzzle|libwww|perl|ruby|php/|scan|check|validator|archive|ia_archiver~i';

    public static function isBot(?string $userAgent): bool
    {
        $ua = trim((string) $userAgent);

        // Every browser people use (phones and the Reader app's web view included)
        // starts with "Mozilla/". Anything else is a program.
        if ($ua === '' || ! str_starts_with($ua, 'Mozilla/') || strlen($ua) > 1000) {
            return true;
        }

        return (bool) preg_match(self::BOT_PATTERN, $ua);
    }

    public static function shouldCount(Request $request): bool
    {
        if (! $request->isMethod('GET') || $request->user()?->is_owner) {
            return false;
        }

        // Browsers that load a page ahead of time say so; that is not a visit yet.
        $purpose = strtolower($request->header('Sec-Purpose', $request->header('Purpose', $request->header('X-Moz', ''))));
        if (str_contains($purpose, 'prefetch') || str_contains($purpose, 'prerender')) {
            return false;
        }

        return ! self::isBot($request->userAgent());
    }

    /** Count a visit to a published post. Never breaks the page if counting fails. */
    public static function recordView(Post $post, Request $request): bool
    {
        if (! $post->isPublished() || ! self::shouldCount($request)) {
            return false;
        }

        try {
            return self::count($post->id, (string) $request->ip(), (string) $request->userAgent());
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    /** Adds one view unless the same viewer already opened this post today. */
    public static function count(int $postId, string $ip, string $userAgent, ?Carbon $at = null): bool
    {
        $day = ($at ?? now())->toDateString();
        $hash = substr(hash_hmac('sha256', $day."\n".$postId."\n".$ip."\n".$userAgent, (string) config('app.key')), 0, 40);

        if (DB::table('post_viewers')->insertOrIgnore(['post_id' => $postId, 'hash' => $hash, 'day' => $day]) === 0) {
            return false;
        }

        DB::table('posts')->where('id', $postId)->increment('views_count');
        if (DB::table('post_view_days')->where('post_id', $postId)->where('day', $day)->increment('views') === 0
            && DB::table('post_view_days')->insertOrIgnore(['post_id' => $postId, 'day' => $day, 'views' => 1]) === 0) {
            // Another request made today's row a moment ago.
            DB::table('post_view_days')->where('post_id', $postId)->where('day', $day)->increment('views');
        }

        // Once a day, forget the viewers from before yesterday.
        if (Cache::add('post-viewers-pruned:'.$day, 1, now()->addDays(2))) {
            DB::table('post_viewers')->where('day', '<', Carbon::parse($day)->subDay()->toDateString())->delete();
        }

        return true;
    }

    public static function normalizePeriod(mixed $days): int
    {
        $days = (int) $days;

        return in_array($days, self::PERIODS, true) ? $days : 30;
    }

    /** First day inside the period, or null for all time. */
    private static function since(int $days): ?string
    {
        return $days > 0 ? now()->subDays($days - 1)->toDateString() : null;
    }

    /** Views per post in the period: [post_id => views]. */
    public static function viewsInPeriod(int $days, ?array $postIds = null): array
    {
        $q = DB::table('post_view_days')->select('post_id', DB::raw('sum(views) as total'))->groupBy('post_id');
        if ($since = self::since($days)) {
            $q->where('day', '>=', $since);
        }
        if ($postIds !== null) {
            $q->whereIn('post_id', $postIds);
        }

        return $q->pluck('total', 'post_id')->map(fn ($n) => (int) $n)->all();
    }

    /** Site totals for the period. All time uses the totals kept on the posts. */
    public static function totals(int $days): array
    {
        $since = self::since($days);
        $postType = (new Post)->getMorphClass();

        $views = $since
            ? (int) DB::table('post_view_days')->where('day', '>=', $since)->sum('views')
            : (int) Post::sum('views_count');
        $reactions = DB::table('likes')->where('likeable_type', $postType)
            ->when($since, fn ($q) => $q->where('updated_at', '>=', $since))->count();
        $comments = DB::table('comments')->where('status', \App\Models\Comment::APPROVED)
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))->count();

        return ['views' => $views, 'reactions' => $reactions, 'comments' => $comments];
    }

    /** Views per day over the period (at most a year), oldest first, with empty days as 0. */
    public static function daily(int $days): array
    {
        $days = $days > 0 ? min($days, 365) : 30;
        $since = now()->subDays($days - 1)->startOfDay();
        $rows = DB::table('post_view_days')->where('day', '>=', $since->toDateString())
            ->select('day', DB::raw('sum(views) as total'))->groupBy('day')->pluck('total', 'day');

        $out = [];
        for ($d = $since->copy(); $d->lte(now()); $d->addDay()) {
            $key = $d->toDateString();
            $out[$key] = (int) ($rows[$key] ?? $rows[$key.' 00:00:00'] ?? 0);
        }

        return $out;
    }

    /**
     * Published posts with their views (all time and in the period), reactions and
     * comments, sorted. Reactions and comments are the post's totals.
     *
     * @return Collection<int, array{post: Post, views: int, views_period: int, reactions: int, comments: int}>
     */
    public static function posts(int $days, string $sort = 'views', int $limit = 20): Collection
    {
        $sort = in_array($sort, self::SORTS, true) ? $sort : 'views';
        $limit = max(1, min($limit, 200));
        $period = self::viewsInPeriod($days);

        $query = Post::published()->select(['id', 'user_id', 'type', 'title', 'slug', 'body', 'body_format', 'published_at',
            'views_count', 'likes_count', 'reaction_counts', 'comments_count', 'shares_count']);

        if ($sort === 'views' && $days > 0) {
            // Most viewed in the period first; posts with no views there keep their date order.
            $ids = collect($period)->sortDesc()->keys()->take($limit)->all();
            $posts = $ids ? $query->whereIn('id', $ids)->get()->sortBy(fn (Post $p) => array_search($p->id, $ids))->values() : collect();
            if ($posts->count() < $limit) {
                $posts = $posts->concat(Post::published()->whereNotIn('id', $ids)->latest('published_at')->latest('id')
                    ->limit($limit - $posts->count())->get());
            }
        } else {
            match ($sort) {
                'views' => $query->orderByDesc('views_count'),
                'reactions' => $query->orderByDesc('likes_count'),
                'comments' => $query->orderByDesc('comments_count'),
                default => null,
            };
            $posts = $query->latest('published_at')->latest('id')->limit($limit)->get();
        }

        return $posts->map(fn (Post $p) => [
            'post' => $p,
            'views' => (int) $p->views_count,
            'views_period' => $days > 0 ? ($period[$p->id] ?? 0) : (int) $p->views_count,
            'reactions' => array_sum($p->reactionCounts()),
            'reaction_counts' => $p->reactionCounts(),
            'comments' => (int) $p->comments_count,
        ]);
    }

    /** One post's numbers, for the owner under the post and in the owner tools. */
    public static function forPost(Post $post): array
    {
        $views = self::viewsInPeriod(7, [$post->id]);
        $month = self::viewsInPeriod(30, [$post->id]);

        return [
            'views' => (int) $post->views_count,
            'views_last_7_days' => $views[$post->id] ?? 0,
            'views_last_30_days' => $month[$post->id] ?? 0,
            'reactions' => array_sum($post->reactionCounts()),
            'reaction_counts' => $post->reactionCounts(),
            'comments' => (int) $post->comments_count,
            'shares' => (int) $post->shares_count,
        ];
    }
}
