<?php
// Checks pinning posts to the sidebar (runs inside a database transaction that is rolled back). Run: php tests/pinned-posts.php
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{Post, User};
use Illuminate\Support\Facades\DB;
$ok = 0; $bad = 0;
function t($name, $got, $want) { global $ok, $bad; if ($got === $want) { $ok++; } else { $bad++; echo "FAIL $name\n  got:  ".var_export($got, true)."\n  want: ".var_export($want, true)."\n"; } }
DB::beginTransaction();
try {
    $owner = User::create(['name' => 'Test owner', 'email' => 'pin-test-'.uniqid().'@example.com', 'password' => 'x-'.uniqid(), 'is_owner' => true]);
    Post::query()->update(['pinned_order' => null]);
    $mk = fn ($n) => Post::create(['user_id' => $owner->id, 'type' => 'status', 'slug' => 'pin-test-'.$n.'-'.uniqid(), 'body' => "Post $n", 'status' => 'published', 'published_at' => now()]);
    [$a, $b, $c] = [$mk('a'), $mk('b'), $mk('c')];
    $order = fn () => Post::pinned()->pluck('body')->all();
    $a->pinAt(null); $b->pinAt(null); $c->pinAt(null);
    t('pinned in order', $order(), ['Post a', 'Post b', 'Post c']);
    $c->refresh()->pinAt(1);
    t('move to top', $order(), ['Post c', 'Post a', 'Post b']);
    $a->refresh()->pinAt(99);
    t('position past the end goes last', $order(), ['Post c', 'Post b', 'Post a']);
    $b->refresh()->unpin();
    t('unpin renumbers', Post::pinned()->pluck('pinned_order')->all(), [1, 2]);
    $c->refresh()->deleteWithEverything();
    t('delete renumbers', Post::pinned()->get()->map(fn ($p) => [$p->body, $p->pinned_order])->all(), [['Post a', 1]]);
} finally {
    DB::rollBack();
}
echo "$ok passed, $bad failed\n";
exit($bad ? 1 : 0);
