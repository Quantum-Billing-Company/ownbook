<?php
// Checks for Facebook link handling (no network). Run: php tests/facebook-links.php
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Support\{FacebookLink as F, Embed, RichText};
$ok = 0; $bad = 0;
function t($name, $got, $want) { global $ok, $bad; if ($got === $want) { $ok++; } else { $bad++; echo "FAIL $name\n  got:  ".var_export($got, true)."\n  want: ".var_export($want, true)."\n"; } }
$canon = 'https://www.facebook.com/moh700/posts/pfbid02S17VL7h7E9ztKusmXmFUzGSr2oXMgHhrDmSgDp3NcXtB3MPyW5S6w1Z8cp6aZk8ql';
foreach (['https://www.facebook.com/share/p/1KtxUKAyLJ/', 'https://m.facebook.com/share/v/abc123/', 'https://web.facebook.com/share/r/XyZ/', 'https://fb.watch/qWeRtY/'] as $u) t("needs $u", F::needsResolving($u), true);
foreach ([$canon, 'https://www.facebook.com/permalink.php?story_fbid=1&id=2', 'https://m.facebook.com/story.php?story_fbid=1&id=2', 'https://www.facebook.com/watch/?v=123', 'https://www.facebook.com/reel/987', 'https://www.facebook.com/someone/videos/555/', 'https://www.facebook.com/photo/?fbid=42&set=a.1', 'https://www.facebook.com/groups/abc/posts/123/'] as $u) { t("needs-not $u", F::needsResolving($u), false); t("canonical $u", F::isCanonical($u), true); }
t('not canonical: login', F::isCanonical('https://www.facebook.com/login/?next=x'), false);
t('not canonical: profile', F::isCanonical('https://www.facebook.com/moh700'), false);
t('clean drops tracking', F::clean($canon.'?rdid=njtb&share_url=https%3A%2F%2Fwww.facebook.com%2Fshare%2Fp%2F1KtxUKAyLJ%2F'), $canon);
t('clean keeps story ids, www host', F::clean('https://m.facebook.com/story.php?story_fbid=1&id=2&mibextid=x'), 'https://www.facebook.com/story.php?story_fbid=1&id=2');
// resolve with fake fetchers (no network)
$redirect = function ($u, $stopAt) use ($canon) { $loc = $canon.'?rdid=a&share_url=x'; return $stopAt($loc) ? ['url' => $loc, 'body' => ''] : ['url' => $u, 'body' => '']; };
t('resolve via redirect', F::resolve('https://www.facebook.com/share/p/1KtxUKAyLJ/', $redirect), $canon);
t('resolve via og:url', F::resolve('https://fb.watch/abc/', fn ($u, $s) => ['url' => 'https://www.facebook.com/watch/', 'body' => '<meta property="og:url" content="https://www.facebook.com/someone/videos/555/?ref=x" />']), 'https://www.facebook.com/someone/videos/555/');
t('resolve: login page means not public', F::resolve('https://www.facebook.com/share/p/zzz/', fn ($u, $s) => ['url' => 'https://www.facebook.com/login/?next=x', 'body' => '<html>Log in</html>']), null);
t('resolve: network error', F::resolve('https://www.facebook.com/share/p/zzz/', function () { throw new RuntimeException('blocked'); }), null);
// Embed
t('share link not embedded', Embed::detect('https://www.facebook.com/share/p/1KtxUKAyLJ/'), null);
t('fb.watch not embedded', Embed::detect('https://fb.watch/qWeRtY/'), null);
$e = Embed::detect($canon.'?rdid=a');
t('canonical post embedded', [$e['kind'] ?? null, $e['href'] ?? null], ['post', $canon]);
t('video embedded', Embed::detect('https://www.facebook.com/someone/videos/555/')['kind'] ?? null, 'video');
t('watch?v embedded as video', Embed::detect('https://www.facebook.com/watch/?v=123')['kind'] ?? null, 'video');
t('reel embedded as video', Embed::detect('https://www.facebook.com/reel/987')['kind'] ?? null, 'video');
t('open-on-facebook link', str_contains((string) Embed::html($e), 'Open on Facebook'), true);
t('youtube still works', Embed::detect('https://youtu.be/dQw4w9WgXcQ')['provider'] ?? null, 'YouTube');
t('old share figure renders as link', str_contains((string) RichText::render('<figure data-embed="https://www.facebook.com/share/p/1KtxUKAyLJ/"></figure>'), '<a href="https://www.facebook.com/share/p/1KtxUKAyLJ/"'), true);
echo "$ok passed, $bad failed\n";
exit($bad ? 1 : 0);
