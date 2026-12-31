<?php
// Checks the page editor: cleaning, order, links and access (rolled back afterwards). Run: php tests/pages.php
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\Page;
use App\Support\RichText;
use Illuminate\Support\Facades\DB;
$ok = 0; $bad = 0;
function t($name, $got, $want) { global $ok, $bad; if ($got === $want) { $ok++; } else { $bad++; echo "FAIL $name\n  got:  ".var_export($got, true)."\n  want: ".var_export($want, true)."\n"; } }
$get = fn ($uri) => $kernel->handle(Illuminate\Http\Request::create($uri));
@touch(storage_path('installed'));

// HTML
$c = fn ($h) => RichText::cleanPage($h);
t('scripts and handlers go', $c('<p onclick="x()">Hi<script>alert(1)</script></p><form><input name=a></form>'), '<p>Hi</p>');
t('javascript links go', str_contains($c('<a href="javascript:alert(1)">x</a>'), 'javascript'), false);
t('safe styles stay', $c('<div style="color: red; display:flex; gap:10px">A</div>'), '<div style="color:red;display:flex;gap:10px">A</div>');
t('gradient stays', str_contains($c('<div style="background:linear-gradient(90deg,#fff,rgb(1,2,3))">A</div>'), 'linear-gradient'), true);
foreach (['position:fixed', 'background:url(https://evil.test/a.png)', 'background:u\\72l(x)', 'width:expression(alert(1))', 'margin-top:-500px', 'margin:0 -9px', 'background:image-set(&quot;a&quot; 1x)', 'color:red/**/'] as $style) {
    t("style removed: $style", $c('<div style="'.$style.'">A</div>'), '<div>A</div>');
}
t('h1 becomes h2', $c('<h1>T</h1>'), '<h2>T</h2>');
t('YouTube frame becomes a player', $c('<iframe width="5" src="https://www.youtube.com/embed/dQw4w9WgXcQ" allowfullscreen></iframe>'), '<figure data-embed="https://www.youtube.com/embed/dQw4w9WgXcQ"></figure>');
t('other frames go', $c('<iframe src="https://evil.test/"></iframe>'), '');
t('articles still have no styles', RichText::clean('<p style="color:red">A</p>'), '<p>A</p>');

DB::beginTransaction();
try {
    Page::query()->delete();
    $make = function (string $title, array $more = []) { $p = new Page($more + ['title' => $title, 'slug' => Page::uniqueSlug($title), 'is_published' => true, 'show_in_menu' => false]); $p->setBody('<p>Text of '.$title.'</p>', 'html'); $p->save(); return $p; };
    $a = $make('Alpha', ['show_in_menu' => true]);
    $b = $make('Beta', ['show_in_footer' => true]);
    $g = $make('Gamma', ['show_in_sidebar' => true]);
    $d = $make('Delta', ['show_in_footer' => true]);
    $draft = $make('Secret', ['show_in_footer' => true, 'show_in_menu' => true]);
    $draft->update(['is_published' => false]);
    $names = fn () => Page::ordered()->pluck('title')->all();
    t('new pages go last', $names(), ['Alpha', 'Beta', 'Gamma', 'Delta', 'Secret']);
    $d->move(-1); $d->move(-1);
    t('move up', $names(), ['Alpha', 'Delta', 'Beta', 'Gamma', 'Secret']);
    $a->move(-1);
    t('the first one cannot go higher', $names()[0], 'Alpha');
    t('footer links follow the order, without drafts', Page::linkedIn('show_in_footer')->pluck('title')->all(), ['Delta', 'Beta']);

    $html = (string) $get('/')->getContent();
    $part = fn ($from, $to) => ($i = strpos($html, $from)) === false ? '' : substr($html, $i, strpos($html, $to, $i) - $i);
    t('header', [str_contains($part('<nav class="menu">', '</nav>'), 'Alpha'), str_contains($part('<nav class="menu">', '</nav>'), 'Beta')], [true, false]);
    t('sidebar', str_contains($part('<aside class="side">', '</aside>'), '>Gamma</a>'), true);
    t('footer', str_contains($part('<footer>', '</footer>'), '>Beta</a>'), true);
    t('drafts are not linked', str_contains($html, 'Secret'), false);
    t('page shows', str_contains((string) $get('/p/beta')->getContent(), '<p>Text of Beta</p>'), true);
    t('draft page is hidden', $get('/p/secret')->getStatusCode(), 404);
    foreach (['/dashboard/pages', '/dashboard/pages/new', '/dashboard/pages/'.$a->id.'/edit'] as $uri) { t("visitors can't open $uri", $get($uri)->getStatusCode(), 302); }

    $md = new Page(['title' => 'Old', 'slug' => 'old-md', 'is_published' => true]);
    $md->setBody("Hello **you**", 'markdown'); $md->save();
    t('Markdown pages still work and open as HTML in the editor', [str_contains((string) $md->fresh()->bodyHtml(), '<strong>you</strong>'), $md->editorHtml()], [true, '<p>Hello <strong>you</strong></p>']);
} finally {
    DB::rollBack();
}
echo "$ok passed, $bad failed\n";
exit($bad ? 1 : 0);
