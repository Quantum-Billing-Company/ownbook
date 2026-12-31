<?php
// Checks video uploads in pieces, the file check, privacy cleaning and clean-up. Run: php tests/video.php
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\User;
use App\Support\ActivityPub\Federation;
use App\Support\PostWriter;
use App\Support\VideoUpload;
use Illuminate\Support\Facades\DB;
$ok = 0; $bad = 0;
function t($name, $got, $want) { global $ok, $bad; if ($got === $want) { $ok++; } else { $bad++; echo "FAIL $name\n  got:  ".var_export($got, true)."\n  want: ".var_export($want, true)."\n"; } }
function atom(string $type, string $data): string { return pack('N', strlen($data) + 8).$type.$data; }
function send(string $data, int $piece = 100): VideoUpload {
    $u = VideoUpload::start('../my clip.mov', strlen($data));
    $tmp = tempnam(sys_get_temp_dir(), 'ob');
    foreach (str_split($data, $piece) as $i => $part) { file_put_contents($tmp, $part); $u->append($tmp, $i * $piece); }
    unlink($tmp);
    return $u;
}
function fails(string $data): string { $u = send($data); try { VideoUpload::take($u->id); return 'accepted'; } catch (InvalidArgumentException $e) { return $e->getMessage(); } finally { $u->delete(); } }

$hdlr = fn ($kind) => atom('hdlr', "\0\0\0\0\0\0\0\0".$kind.str_repeat("\0", 13));
$moov = fn ($kind) => atom('moov', atom('mvhd', str_repeat("\0", 100)).atom('trak', atom('mdia', $hdlr($kind)))
    .atom('udta', atom("\xA9xyz", '+24.7136+046.6753/')).atom('meta', 'com.apple.quicktime.location.ISO6709'));
$ftyp = atom('ftyp', 'qt  '."\0\0\0\0".'qt  ');
$mdat = atom('mdat', str_repeat('frames ', 100));
$movie = $ftyp.$mdat.$moov('vide');

// Pieces
$tmp = tempnam(sys_get_temp_dir(), 'ob');
file_put_contents($tmp, 'abcde');
$u = VideoUpload::start('a.mp4', 8);
t('first piece', [$u->append($tmp, 0), $u->offset()], [true, 5]);
t('a repeated piece is refused', [$u->append($tmp, 0), $u->offset()], [false, 5]);
t('more than the announced size is refused', [$u->append($tmp, 5), $u->offset()], [false, 5]);
file_put_contents($tmp, 'fgh');
t('goes on where it stopped', [VideoUpload::find($u->id)->append($tmp, 5), $u->isComplete()], [true, true]);
unlink($tmp);
$u->delete();
t('deleted upload is gone', VideoUpload::find($u->id), null);
t('ids are checked', VideoUpload::find('../../../.env'), null);
t('a piece fits the host limits', VideoUpload::pieceSize() < ini_parse_quantity(ini_get('post_max_size')) || ! (int) ini_get('post_max_size'), true);
try { VideoUpload::start('big.mp4', VideoUpload::MAX + 1); $r = 'accepted'; } catch (InvalidArgumentException) { $r = 'refused'; }
t('too big', $r, 'refused');

// What is accepted
t('a script is refused', fails('<?php echo 1; '.str_repeat('x', 300)), 'Only MP4, MOV and WebM videos are accepted.');
t('audio only is refused', fails($ftyp.$mdat.$moov('soun')), 'Only MP4, MOV and WebM videos are accepted.');
t('a cut file is refused', fails(substr($movie, 0, 400)), 'This video file is not complete. Export or copy it again, then upload it.');
t('no index is refused', fails($ftyp.$mdat), 'This video file is not complete. Export or copy it again, then upload it.');

DB::beginTransaction();
$files = [];
try {
    $owner = User::create(['name' => 'Test owner', 'email' => 'video-test-'.uniqid().'@example.com', 'password' => 'x-'.uniqid(), 'is_owner' => true]);
    $gd = imagecreatetruecolor(64, 36); ob_start(); imagejpeg($gd); $jpeg = ob_get_clean();
    $w = new PostWriter;

    $u = VideoUpload::start('half.mp4', 10);
    try { $w->create($owner, ['video' => ['upload' => $u->id]]); $r = 'accepted'; } catch (InvalidArgumentException $e) { $r = $e->getMessage(); }
    t('unfinished upload cannot be posted', $r, 'The video has not finished uploading.');
    $u->delete();

    $post = $w->create($owner, ['video' => ['upload' => send($movie)->id, 'poster' => ['binary' => $jpeg], 'width' => 1920, 'height' => 1080, 'duration' => 75]]);
    $v = $post->videos()->first();
    $files = [public_path($v->path), public_path($v->poster_path)];
    $stored = file_get_contents($files[0]);
    t('post type', $post->type, 'video');
    t('MOV is served as MP4', [$v->mime, $v->extension(), $v->original_name], ['video/mp4', 'mp4', '..my clip.mov']);
    t('size and length', [$v->width, $v->height, $v->duration], [1920, 1080, 75]);
    t('location is removed', str_contains($stored, '24.7136') || str_contains($stored, 'ISO6709'), false);
    t('nothing else moved', [strlen($stored), substr($stored, 0, strlen($ftyp.$mdat))], [strlen($movie), $ftyp.$mdat]);
    t('feed links the video', str_contains($post->feedHtml(), $v->url()), true);
    t('fediverse gets the video', Federation::note($post)['attachment'][0]['mediaType'] ?? null, 'video/mp4');

    $w->update($post, ['video' => ['upload' => send("\x1A\x45\xDF\xA3\x9FB\x82\x84webm".str_repeat("\0", 200))->id]]);
    $new = $post->fresh()->videos();
    t('a new video replaces the old one', [$new->count(), $new->first()->mime, is_file($files[0]), is_file($files[1])], [1, 'video/webm', false, false]);
    $files = [public_path($new->first()->path)];
    $post->fresh()->delete();
    t('deleting the post deletes the file', is_file($files[0]), false);
} finally {
    DB::rollBack();
    foreach ($files as $f) { @unlink($f); }
}
echo "$ok passed, $bad failed\n";
exit($bad ? 1 : 0);
