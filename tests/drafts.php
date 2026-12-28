<?php
// Checks which posts count as drafts or scheduled (inside a transaction that is rolled back). Run: php tests/drafts.php
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{Post, User};
use App\Support\PostWriter;
use Illuminate\Support\Facades\DB;
$ok = 0; $bad = 0;
function t($name, $got, $want) { global $ok, $bad; if ($got === $want) { $ok++; } else { $bad++; echo "FAIL $name\n  got:  ".var_export($got, true)."\n  want: ".var_export($want, true)."\n"; } }
DB::beginTransaction();
try {
    $owner = User::create(['name' => 'Test owner', 'email' => 'draft-test-'.uniqid().'@example.com', 'password' => 'x-'.uniqid(), 'is_owner' => true]);
    $w = new PostWriter;
    $draft = $w->create($owner, ['body' => 'A draft', 'status' => 'draft', 'fetch_preview' => false]);
    $later = $w->create($owner, ['body' => 'Later', 'publish_at' => now()->addDay()->toDateTimeString(), 'fetch_preview' => false]);
    $live = $w->create($owner, ['body' => 'Live', 'fetch_preview' => false]);
    $ids = fn ($q) => $q->whereIn('id', [$draft->id, $later->id, $live->id])->orderBy('id')->pluck('body')->all();
    t('unpublished = draft + scheduled', $ids(Post::unpublished()), ['A draft', 'Later']);
    t('published = live only', $ids(Post::published()), ['Live']);
    t('scheduled flag', [$draft->isScheduled(), $later->isScheduled(), $live->isScheduled()], [false, true, false]);
    $w->update($draft, ['status' => 'published']);
    t('publishing a draft makes it live', $draft->fresh()->isPublished(), true);
    $w->update($live, ['status' => 'draft']);
    t('moving to drafts hides it', $live->fresh()->isPublished(), false);
} finally {
    DB::rollBack();
}
echo "$ok passed, $bad failed\n";
exit($bad ? 1 : 0);
