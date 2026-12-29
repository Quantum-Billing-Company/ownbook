<?php
// Checks simple stats: which visits count as views, once per person per day, and that
// deleting a post removes its view rows (runs inside a rolled-back transaction).
// Run: php tests/post-stats.php
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{Post, User};
use App\Support\PostStats;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
$ok = 0; $bad = 0;
function t($name, $got, $want) { global $ok, $bad; if ($got === $want) { $ok++; } else { $bad++; echo "FAIL $name\n  got:  ".var_export($got, true)."\n  want: ".var_export($want, true)."\n"; } }

$chrome = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';
$iphone = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1';
$webview = 'Mozilla/5.0 (Linux; Android 14; Pixel 8 Build/AP2A; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/131.0.0.0 Mobile Safari/537.36';
$fbApp = 'Mozilla/5.0 (Linux; Android 14; SM-S918B Build/UP1A; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/131.0 Mobile Safari/537.36 [FB_IAB/FB4A;FBAV/490.0.0.0;]';
foreach (['chrome' => $chrome, 'iphone' => $iphone, 'android web view' => $webview, 'facebook app browser' => $fbApp] as $name => $ua) {
    t("person: $name", PostStats::isBot($ua), false);
}
foreach ([
    'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
    'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm) Chrome/116.0.1938.76 Safari/537.36',
    'facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)',
    'WhatsApp/2.23.20.0',
    'TelegramBot (like TwitterBot)',
    'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/120.0.0.0 Safari/537.36',
    'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.2; +https://openai.com/gptbot)',
    'curl/8.5.0',
    'okhttp/4.12.0',
    '',
] as $ua) {
    t('program: '.substr($ua, 0, 40), PostStats::isBot($ua), true);
}

$req = function (string $ua, array $headers = []) {
    $r = Request::create('/posts/x', 'GET', [], [], [], ['HTTP_USER_AGENT' => $ua, 'REMOTE_ADDR' => '203.0.113.7']);
    foreach ($headers as $k => $v) { $r->headers->set($k, $v); }
    return $r;
};
t('prefetch is not a view', PostStats::shouldCount($req($chrome, ['Sec-Purpose' => 'prefetch;prerender'])), false);
t('normal visit counts', PostStats::shouldCount($req($chrome)), true);

DB::beginTransaction();
try {
    $owner = User::create(['name' => 'Test owner', 'email' => 'stats-test-'.uniqid().'@example.com', 'password' => 'x-'.uniqid(), 'is_owner' => true]);
    $post = Post::create(['user_id' => $owner->id, 'type' => 'status', 'slug' => 'stats-test-'.uniqid(), 'body' => 'Hello', 'status' => 'published', 'published_at' => now()->subDays(3)]);
    $draft = Post::create(['user_id' => $owner->id, 'type' => 'status', 'slug' => 'stats-draft-'.uniqid(), 'body' => 'Draft', 'status' => 'draft']);

    t('first view counts', PostStats::recordView($post, $req($chrome)), true);
    t('reload the same day does not', PostStats::recordView($post, $req($chrome)), false);
    t('another browser counts', PostStats::recordView($post, $req($iphone)), true);
    t('bot does not', PostStats::recordView($post, $req('Mozilla/5.0 (compatible; Googlebot/2.1)')), false);
    t('draft does not', PostStats::recordView($draft, $req($chrome)), false);
    $ownerReq = $req($chrome); $ownerReq->setUserResolver(fn () => $owner);
    t('owner does not', PostStats::recordView($post, $ownerReq), false);
    t('same person yesterday counts', PostStats::count($post->id, '203.0.113.7', $chrome, now()->subDay()), true);
    t('total on the post', (int) $post->fresh()->views_count, 3);
    t('no IP address stored', DB::table('post_viewers')->where('hash', 'like', '%203.0.113%')->count(), 0);

    t('views in 7 days', PostStats::viewsInPeriod(7, [$post->id]), [$post->id => 3]);
    $daily = PostStats::daily(7);
    t('daily has 7 days', count($daily), 7);
    t('today in daily', end($daily) >= 2, true);
    t('totals 30 days', PostStats::totals(30)['views'] >= 3, true);
    $list = PostStats::posts(7, 'views', 200);
    t('most viewed list has the post', $list->firstWhere(fn ($r) => $r['post']->id === $post->id)['views_period'] ?? null, 3);
    $nums = $list->pluck('views_period')->all(); $sorted = $nums; rsort($sorted);
    t('most viewed sorted', $nums, $sorted);
    t('forPost', array_intersect_key(PostStats::forPost($post->fresh()), ['views' => 0, 'views_last_7_days' => 0]), ['views' => 3, 'views_last_7_days' => 3]);

    // Old viewer rows are removed once a day.
    DB::table('post_viewers')->insert(['post_id' => $post->id, 'hash' => str_repeat('a', 40), 'day' => now()->subDays(5)->toDateString()]);
    \Illuminate\Support\Facades\Cache::forget('post-viewers-pruned:'.now()->toDateString());
    PostStats::count($post->id, '198.51.100.1', $chrome);
    t('old viewers forgotten', DB::table('post_viewers')->where('day', '<', now()->subDay()->toDateString())->count(), 0);

    $post->fresh()->deleteWithEverything();
    t('delete removes day rows', DB::table('post_view_days')->where('post_id', $post->id)->count(), 0);
    t('delete removes viewer rows', DB::table('post_viewers')->where('post_id', $post->id)->count(), 0);
} finally {
    DB::rollBack();
}
echo "$ok passed, $bad failed\n";
exit($bad ? 1 : 0);
