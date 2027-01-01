<?php
// Checks that the browser extension's import recognises a post that is already on the site
// even under another address: Facebook gives one post different pfbid links on different
// visits, a photo post can come as a photo address, and the owner may have written the
// post on the site first. Runs inside a transaction that is rolled back.
// Run: php tests/import-dedupe.php
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\Api\ImportController;
use App\Models\{Post, Setting, User};
use App\Support\{ContentHash, PostWriter};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

$ok = 0; $bad = 0;
function t($name, $got, $want) { global $ok, $bad; if ($got === $want) { $ok++; } else { $bad++; echo "FAIL $name\n  got:  ".var_export($got, true)."\n  want: ".var_export($want, true)."\n"; } }

function import(array $body): array
{
    $r = Request::create('/api/import', 'POST', [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer test-import-key', 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], json_encode($body));
    $res = app(ImportController::class)->store($r);

    return [$res->getStatusCode(), $res->getData(true)];
}

// The fingerprint: only letters and digits, the extension's own lines left out.
t('same words, other spacing and emoji', ContentHash::of("Hello   friends,\nthis is my post about accounting systems 😀"), ContentHash::of('hello friends this is my post about ACCOUNTING systems'));
t('See more label ignored', ContentHash::of('A long post about many things that matter… See more'), ContentHash::of('A long post about many things that matter'));
t('short text has none', ContentHash::of('Good morning'), null);
t('share line alone has none', ContentHash::of('Shared a post by Some Page.'), null);
t('share keeps my words only', ContentHash::of("My own words about this shared video clip\n\nShared a post by Other Page."), ContentHash::of('My own words about this shared video clip'));
t('quoted words left out', ContentHash::of("My reply to this quoted post right here\n\nQuoting @someone:\n\n> their words"), ContentHash::of('My reply to this quoted post right here'));

DB::beginTransaction();
try {
    $owner = User::where('is_owner', true)->orderBy('id')->first()
        ?? User::create(['name' => 'Test owner', 'email' => 'import-test-'.uniqid().'@example.com', 'password' => 'x-'.uniqid(), 'is_owner' => true]);
    Setting::put('import_token_hash', hash('sha256', 'test-import-key'));
    $text = 'Today I saw more than a hundred posts about accounting and cashier systems '.uniqid();

    [$s1, $d1] = import(['source_url' => 'https://www.facebook.com/moh700/posts/pfbid0AAA'.uniqid(), 'text' => $text]);
    t('first copy is created', $s1, 201);
    [$s2, $d2] = import(['source_url' => 'https://www.facebook.com/moh700/posts/pfbid0BBB'.uniqid(), 'text' => $text."\n\nSee less"]);
    t('same post under a new pfbid address is already there', [$s2, $d2['skipped'] ?? null, $d2['same_text'] ?? null], [200, true, true]);
    [$s3] = import(['source_url' => 'https://www.facebook.com/photo/?fbid='.random_int(1, PHP_INT_MAX), 'text' => $text]);
    t('same post as a photo address is already there', $s3, 200);

    // A post written on the site, then also posted on Facebook.
    $w = new PostWriter;
    $mine = $w->create($owner, ['body' => "**Written on my site first:** notes on a new phone app ".uniqid(), 'fetch_preview' => false]);
    t('site post gets a fingerprint', $mine->fresh()->content_hash !== null, true);
    $fb = str_replace('**', '', $mine->body);
    [$s4, $d4] = import(['source_url' => 'https://www.facebook.com/moh700/posts/pfbid0CCC'.uniqid(), 'text' => $fb]);
    t('Facebook copy of a site post is not added', [$s4, $d4['post']['id'] ?? null], [200, $mine->id]);

    // Editing the words updates the fingerprint.
    $w->update($mine, ['body' => 'Changed words of the post, now about a different subject '.uniqid()]);
    [$s5] = import(['source_url' => 'https://www.facebook.com/moh700/posts/pfbid0DDD'.uniqid(), 'text' => $fb]);
    t('after an edit the old words are new again', $s5, 201);

    // Short posts can repeat honestly.
    [$s6] = import(['source_url' => 'https://www.facebook.com/moh700/posts/pfbid0EEE'.uniqid(), 'text' => 'Good morning']);
    [$s7] = import(['source_url' => 'https://www.facebook.com/moh700/posts/pfbid0FFF'.uniqid(), 'text' => 'Good morning']);
    t('short posts are both copied', [$s6, $s7], [201, 201]);
} finally {
    DB::rollBack();
}
echo "$ok passed, $bad failed\n";
exit($bad ? 1 : 0);
