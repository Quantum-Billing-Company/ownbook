<?php
// Checks the Ownbook Reader list code that runs without network: site addresses, feed reading
// and the one-time proof (settings are restored afterwards). Run: php tests/directory.php
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\Setting;
use App\Support\Directory;
$ok = 0; $bad = 0;
function t($name, $got, $want) { global $ok, $bad; if ($got === $want) { $ok++; } else { $bad++; echo "FAIL $name\n  got:  ".var_export($got, true)."\n  want: ".var_export($want, true)."\n"; } }

t('plain site', Directory::normalizeSite('https://Example.com/'), 'https://example.com');
t('subfolder', Directory::normalizeSite('https://example.com/blog/'), 'https://example.com/blog');
t('query refused', Directory::normalizeSite('https://example.com/?a=1'), null);
t('user refused', Directory::normalizeSite('https://me:pw@example.com'), null);
t('other scheme refused', Directory::normalizeSite('ftp://example.com'), null);
t('odd path refused', Directory::normalizeSite('https://example.com/a b'), null);

$feed = '<?xml version="1.0"?><rss version="2.0"><channel><title>  My &lt;b&gt;site&lt;/b&gt;'."\u{202E}".'</title><description>'.str_repeat('long ', 80).'</description><generator>Ownbook</generator></channel></rss>';
$parsed = Directory::parseFeed($feed);
t('feed title cleaned', $parsed['title'], 'My site');
t('feed description cut', mb_strlen($parsed['description']) <= 200, true);
$threw = false;
try { Directory::parseFeed('<rss version="2.0"><channel><title>x</title><generator>WordPress</generator></channel></rss>'); } catch (InvalidArgumentException) { $threw = true; }
t('other generator refused', $threw, true);
$threw = false;
try { Directory::parseFeed('<!DOCTYPE rss [<!ENTITY x SYSTEM "file:///etc/passwd">]><rss><channel><title>&x;</title><generator>Ownbook</generator></channel></rss>'); } catch (InvalidArgumentException) { $threw = true; }
t('external entity not read', $threw || ! str_contains(Directory::parseFeed('<!DOCTYPE rss [<!ENTITY x SYSTEM "file:///etc/passwd">]><rss><channel><title>a&x;</title><generator>Ownbook</generator></channel></rss>')['title'], 'root:'), true);

$saved = Setting::get('directory_proof');
try {
    $token = str_repeat('A', 40);
    Setting::put('directory_proof', hash('sha256', $token).'|'.(time() + 60));
    t('proof matches', Directory::proofMatches($token), true);
    t('other token refused', Directory::proofMatches(str_repeat('B', 40)), false);
    Setting::put('directory_proof', hash('sha256', $token).'|'.(time() - 1));
    t('expired proof refused', Directory::proofMatches($token), false);
    Setting::put('directory_proof', '');
    t('no proof refused', Directory::proofMatches($token), false);
} finally {
    Setting::put('directory_proof', $saved);
}
t('proof hidden from settings tools', array_key_exists('directory_proof', Setting::publicValues()), false);
echo "$ok passed, $bad failed\n";
exit($bad ? 1 : 0);
