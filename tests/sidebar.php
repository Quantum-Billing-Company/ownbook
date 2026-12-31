<?php
// Checks the order of the sidebar's sections (inside a transaction that is rolled back). Run: php tests/sidebar.php
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{Category, Setting, User};
use App\Support\PostWriter;
use Illuminate\Support\Facades\{Cache, DB};
$ok = 0; $bad = 0;
function t($name, $got, $want) { global $ok, $bad; if ($got === $want) { $ok++; } else { $bad++; echo "FAIL $name\n  got:  ".var_export($got, true)."\n  want: ".var_export($want, true)."\n"; } }
@touch(storage_path('installed'));
$default = array_keys(Setting::SIDEBAR);
DB::beginTransaction();
try {
    Setting::putSidebarOrder([]);
    t('default order, topics second', [Setting::sidebarOrder(), $default[1]], [$default, 'topics']);
    foreach ($default as $key) { t("view for $key", view()->exists('site.sidebar.'.$key), true); }

    Setting::putSidebarOrder(['hashtags', 'topics', 'nonsense', 'topics']);
    t('given first, the rest follow', Setting::sidebarOrder(), array_merge(['hashtags', 'topics'], array_values(array_diff($default, ['hashtags', 'topics']))));

    Setting::put('sidebar_order', 'links,profile');
    $order = Setting::sidebarOrder();
    t('sections missing from a saved order are put in', [count($order), $order[0], $order[1], $order[2]], [count($default), 'links', 'profile', 'topics']);

    $owner = User::create(['name' => 'Test owner', 'email' => 'side-test-'.uniqid().'@example.com', 'password' => 'x-'.uniqid(), 'is_owner' => true]);
    (new PostWriter)->create($owner, ['body' => 'Hi', 'category' => 'Side Test Topic', 'hashtags' => ['sidetest'], 'fetch_preview' => false]);
    Setting::putSidebarOrder(['hashtags', 'topics']);
    $html = (string) $kernel->handle(Illuminate\Http\Request::create('/'))->getContent();
    $side = substr($html, (int) strpos($html, '<aside class="side">'));
    $at = fn ($text) => strpos($side, $text);
    t('the page follows the order', $at('#sidetest') !== false && $at('#sidetest') < $at('Side Test Topic') && $at('Side Test Topic') < $at('profile-card'), true);
} finally {
    DB::rollBack();
    Cache::forget('site_settings');
}
echo "$ok passed, $bad failed\n";
exit($bad ? 1 : 0);
