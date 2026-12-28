<?php
// Checks social links and the About page (inside a transaction that is rolled back). Run: php tests/profile.php
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{Page, Setting};
use Illuminate\Support\Facades\{Cache, DB};
$ok = 0; $bad = 0;
function t($name, $got, $want) { global $ok, $bad; if ($got === $want) { $ok++; } else { $bad++; echo "FAIL $name\n  got:  ".var_export($got, true)."\n  want: ".var_export($want, true)."\n"; } }
DB::beginTransaction();
try {
    $saved = Setting::putSocialLinks(['x' => 'x.com/me', 'whatsapp' => '+966 50 000 0000', 'github' => '', 'unknown' => 'https://e.example']);
    t('links cleaned', $saved, ['x' => 'https://x.com/me', 'whatsapp' => 'https://wa.me/966500000000']);
    Cache::forget('site_settings');
    t('links read back', Setting::socialLinks(), $saved);
    $threw = false;
    try { Setting::putSocialLinks(['instagram' => 'not a link']); } catch (InvalidArgumentException) { $threw = true; }
    t('bad link refused', $threw, true);
    t('javascript: refused', (function () { try { Setting::putSocialLinks(['website' => 'javascript:alert(1)']); return false; } catch (InvalidArgumentException) { return true; } })(), true);
    Setting::putSocialLinks([]);
    Cache::forget('site_settings');
    t('no links hides them', Setting::socialLinks(), []);
    Page::saveAbout("Hello **there**\n\nMore.");
    t('about exists', Page::about()?->excerptText(), 'Hello there More.');
    Page::saveAbout('  ');
    t('empty about removes it', Page::about(), null);
} finally {
    DB::rollBack();
    Cache::forget('site_settings');
}
echo "$ok passed, $bad failed\n";
exit($bad ? 1 : 0);
