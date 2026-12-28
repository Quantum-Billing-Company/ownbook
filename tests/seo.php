<?php
// Checks robots.txt, sitemap.xml and the feed's crawlable page links. Run: php tests/seo.php
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$ok = 0; $bad = 0;
function t($name, $got, $want) { global $ok, $bad; if ($got === $want) { $ok++; } else { $bad++; echo "FAIL $name\n  got:  ".var_export($got, true)."\n  want: ".var_export($want, true)."\n"; } }
$get = function (string $uri) use ($kernel) { $r = $kernel->handle(Illuminate\Http\Request::create($uri)); return [$r->getStatusCode(), (string) $r->getContent(), $r->headers->get('Content-Type')]; };
@touch(getcwd().'/storage/installed');
[$s, $body, $type] = $get('/robots.txt');
t('robots 200', $s, 200);
t('robots names the sitemap', (bool) preg_match('~^Sitemap: https?://\S+/sitemap\.xml$~m', $body), true);
t('robots keeps out the dashboard', str_contains($body, 'Disallow: /dashboard'), true);
[$s, $body, $type] = $get('/sitemap.xml');
t('sitemap 200', $s, 200);
t('sitemap is xml', str_starts_with((string) $type, 'application/xml'), true);
t('sitemap urlset', str_contains($body, '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'), true);
[$s, $body] = $get('/');
t('home 200', $s, 200);
t('home has a canonical link', (bool) preg_match('~<link rel="canonical" href="[^"]+">~', $body), true);
t('home has the feed block', str_contains($body, 'id="feed-posts"') && str_contains($body, 'id="feed-pager"'), true);
[$s, $body, $type] = $get('/feed');
t('feed 200', $s, 200);
t('feed is rss', str_starts_with((string) $type, 'application/rss+xml'), true);
$xml = @simplexml_load_string($body);
t('feed is well-formed XML', $xml !== false, true);
t('feed declares content and media', str_contains($body, 'xmlns:content="http://purl.org/rss/1.0/modules/content/"') && str_contains($body, 'xmlns:media="http://search.yahoo.com/mrss/"'), true);
t('feed has its language', (bool) preg_match('~<language>[a-z]{2,3}(-[A-Za-z]+)?</language>~', $body), true);
if ($xml !== false && isset($xml->channel->item[0])) {
    $content = (string) $xml->channel->item[0]->children('http://purl.org/rss/1.0/modules/content/')->encoded;
    t('items carry the full post', $content !== '', true);
    t('no relative addresses in the post', (bool) preg_match('~\s(src|href)="/(?!/)~', $content), false);
}
[$s] = $get('/?page=999');
t('page past the end is 404', $s, 404);
echo "$ok passed, $bad failed\n";
exit($bad ? 1 : 0);
