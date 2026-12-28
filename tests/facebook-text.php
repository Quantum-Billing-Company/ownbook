<?php
// Checks for cleaning text copied from Facebook (in-memory SQLite). Run: php tests/facebook-text.php
putenv('DB_CONNECTION=sqlite'); putenv('DB_DATABASE=:memory:');
$_ENV['DB_CONNECTION'] = $_SERVER['DB_CONNECTION'] = 'sqlite';
$_ENV['DB_DATABASE'] = $_SERVER['DB_DATABASE'] = ':memory:';
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{Post, Setting, User};
use App\Support\FacebookText as F;
use Illuminate\Support\Facades\{Artisan, DB};
$ok = 0; $bad = 0;
function t($name, $got, $want) { global $ok, $bad; if ($got === $want) { $ok++; } else { $bad++; echo "FAIL $name\n  got:  ".var_export($got, true)."\n  want: ".var_export($want, true)."\n"; } }

$cases = [
    'end of post' => ["سطر  أول \nوسلامتكم 😂 See less", "سطر  أول \nوسلامتكم 😂"],
    'before a shared post' => ["نص See less\n\nShared a post by X:\n\n> quote", "نص\n\nShared a post by X:\n\n> quote"],
    'windows line ends' => ["one See less\r\ntwo", "one\r\ntwo"],
    'inside a sentence' => ['Click See less to close it', 'Click See less to close it'],
    'cut-off post' => ['نص … See more', 'نص … See more'],
    'no label' => ["a  b \n c ", "a  b \n c "],
];
foreach ($cases as $name => [$in, $want]) t($name, F::clean($in), $want);
t('null', F::clean(null), null);

// The migration on existing posts, and a new import through the API.
if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') { echo "FAIL not on the in-memory database (run php artisan config:clear)\n"; exit(1); }
Artisan::call('migrate', ['--force' => true]);
$owner = User::forceCreate(['name' => 'O', 'email' => 'o@example.com', 'password' => 'x', 'is_owner' => true]);
$old = '2020-01-01 00:00:00';
$add = fn ($slug, $body, $src) => DB::table('posts')->insertGetId(['user_id' => $owner->id, 'slug' => $slug, 'body' => $body, 'source_url' => $src, 'created_at' => $old, 'updated_at' => $old]);
$ids = [];
for ($i = 0; $i < 230; $i++) $ids[] = $add("p$i", "نص $i\n سطر See less", "https://www.facebook.com/x/posts/$i");
$own = $add('own', 'my text See less', null);
$only = $add('only', 'See less', 'https://www.facebook.com/x/posts/only');
$m = require database_path('migrations/2026_12_28_000600_remove_see_less_from_facebook_posts.php');
$m->up(); $m->up();
t('all imported posts cleaned', DB::table('posts')->whereIn('id', $ids)->where('body', 'like', '%See less%')->count(), 0);
t('text kept', DB::table('posts')->find($ids[229])->body, "نص 229\n سطر");
t('address and date kept', [DB::table('posts')->find($ids[0])->slug, DB::table('posts')->find($ids[0])->updated_at], ['p0', $old]);
t('posts written on the site untouched', DB::table('posts')->find($own)->body, 'my text See less');
t('label alone', DB::table('posts')->find($only)->body, null);

Setting::put('import_token_hash', hash('sha256', 'imp_test'));
$req = Illuminate\Http\Request::create('/', 'POST', ['source_url' => 'https://www.facebook.com/x/posts/new', 'text' => "جديد\nنص See less", 'publish' => true]);
$req->headers->set('Authorization', 'Bearer imp_test');
$res = $app->make(App\Http\Controllers\Api\ImportController::class)->store($req);
t('import status', $res->getStatusCode(), 201);
t('import cleaned', Post::where('source_url', 'https://www.facebook.com/x/posts/new')->value('body'), "جديد\nنص");
echo "$ok passed, $bad failed\n";
exit($bad ? 1 : 0);
