<?php
// Checks ActivityPub (Mastodon, Threads...): WebFinger, the profile, signed follows,
// delivery of new, edited and deleted posts, and refusing unsigned or forged requests.
// Other servers are replaced by a fake. Runs inside a transaction that is rolled back.
// Run: php tests/activitypub.php
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\{Follower, Post, Setting, User};
use App\Support\ActivityPub\{Federation, Inbox, Outbox, Signature, Transport};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache, DB};

$ok = 0; $bad = 0;
function t($name, $got, $want) { global $ok, $bad; if ($got === $want) { $ok++; } else { $bad++; echo "FAIL $name\n  got:  ".var_export($got, true)."\n  want: ".var_export($want, true)."\n"; } }

/** A pretend fediverse server: serves its actor and records what the site sends. */
class FakeTransport extends Transport
{
    public array $docs = [];
    public array $sent = [];
    public int $answer = 202;

    public function getJson(string $url): array
    {
        $url = strtok($url, '#');
        if (! isset($this->docs[$url])) {
            throw new InvalidArgumentException('HTTP 410');
        }

        return $this->docs[$url];
    }

    public function post(string $url, string $json): array
    {
        $this->sent[] = ['inbox' => $url, 'activity' => json_decode($json, true)];

        return ['status' => $this->answer, 'body' => ''];
    }
}

$remoteKey = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
openssl_pkey_export($remoteKey, $remotePrivate);
$remotePublic = openssl_pkey_get_details($remoteKey)['key'];
$ana = 'https://social.example/users/ana';
$fake = new FakeTransport;
$fake->docs[$ana] = [
    'id' => $ana, 'type' => 'Person', 'preferredUsername' => 'ana', 'name' => 'Ana',
    'inbox' => $ana.'/inbox', 'endpoints' => ['sharedInbox' => 'https://social.example/inbox'],
    'url' => 'https://social.example/@ana', 'icon' => ['type' => 'Image', 'url' => 'https://social.example/ana.png'],
    'publicKey' => ['id' => $ana.'#main-key', 'owner' => $ana, 'publicKeyPem' => $remotePublic],
];
app()->instance(Transport::class, $fake);

/** A request as social.example would send it to the site's inbox. */
function signedPost(array $activity, string $key, string $keyId, ?string $tamper = null): Request
{
    $body = json_encode($activity);
    $url = url('/ap/inbox');
    $h = Signature::sign('POST', $url, $body, $keyId, $key);
    $server = [];
    foreach ($h as $name => $value) {
        $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
    }
    $server['CONTENT_TYPE'] = 'application/activity+json';

    return Request::create($url, 'POST', [], [], [], $server, $tamper ?? $body);
}

DB::beginTransaction();
Cache::flush();
try {
    Setting::put('activitypub_enabled', true);
    Setting::put('activitypub_username', 'tester');
    Setting::put('activitypub_since', '');
    $owner = User::owner() ?? User::create(['name' => 'Test Owner', 'email' => 'ap-'.uniqid().'@example.com', 'password' => 'x-'.uniqid(), 'is_owner' => true]);

    // WebFinger and the profile.
    $wf = Federation::webfinger();
    t('webfinger subject', $wf['subject'], 'acct:tester@'.Federation::host());
    t('webfinger self link', collect($wf['links'])->firstWhere('rel', 'self')['href'], url('/ap/actor'));
    t('own handle', Federation::isOwnActor('acct:tester@'.Federation::host()), true);
    t('other handle', Federation::isOwnActor('acct:someone@'.Federation::host()), false);
    $actor = Federation::actor();
    t('actor id', $actor['id'], url('/ap/actor'));
    t('actor has a public key', str_contains($actor['publicKey']['publicKeyPem'], 'BEGIN PUBLIC KEY'), true);
    t('username from a name', Federation::suggestUsername('Mohamed Ali'), 'mohamed_ali');
    t('username without letters', Federation::suggestUsername('🙂'), 'me');

    // The first sweep only remembers the starting time; posts already on the site are never sent.
    $old = Post::create(['user_id' => $owner->id, 'type' => 'status', 'slug' => 'ap-old-'.uniqid(), 'body' => 'Old post', 'status' => 'published', 'published_at' => now()->subMinute()]);
    Outbox::sweep();
    t('since is set', Setting::get('activitypub_since') !== '', true);

    // An unsigned follow is refused.
    $follow = ['@context' => 'https://www.w3.org/ns/activitystreams', 'id' => 'https://social.example/follows/1', 'type' => 'Follow', 'actor' => $ana, 'object' => url('/ap/actor')];
    $unsigned = Request::create(url('/ap/inbox'), 'POST', [], [], [], ['CONTENT_TYPE' => 'application/activity+json'], json_encode($follow));
    t('unsigned follow', Inbox::handle($unsigned)[0], 401);

    // A body changed after signing is refused.
    $forged = signedPost($follow, $remotePrivate, $ana.'#main-key', json_encode(['type' => 'Follow', 'actor' => $ana, 'object' => url('/ap/actor'), 'id' => 'https://social.example/x']));
    t('changed body', Inbox::handle($forged)[0], 401);

    // Someone else's key signing for Ana is refused.
    $other = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($other, $otherPrivate);
    t('wrong key', Inbox::handle(signedPost($follow, $otherPrivate, $ana.'#main-key'))[0], 401);
    t('no follower yet', Follower::count(), 0);

    // A real follow: stored, and an Accept goes to Ana's own inbox.
    [$status] = Inbox::handle(signedPost($follow, $remotePrivate, $ana.'#main-key'));
    t('follow accepted', $status, 202);
    $f = Follower::findActor($ana);
    t('follower stored', $f?->handle(), '@ana@social.example');
    t('delivers to the shared inbox', $f?->deliveryInbox(), 'https://social.example/inbox');
    Outbox::flush(5);
    t('accept sent', $fake->sent[0]['activity']['type'] ?? null, 'Accept');
    t('accept to personal inbox', $fake->sent[0]['inbox'] ?? null, $ana.'/inbox');
    t('accept names the follow', $fake->sent[0]['activity']['object']['id'] ?? null, 'https://social.example/follows/1');

    // What the site sends is signed with its own key, and the signature checks out.
    $json = json_encode($fake->sent[0]['activity']);
    $h = Signature::sign('POST', $ana.'/inbox', $json, Federation::keyId(), Federation::keys()['private']);
    $headers = ['host' => 'social.example', 'date' => $h['Date'], 'digest' => $h['Digest'], 'content-type' => $h['Content-Type']];
    $ok2 = true;
    try { Signature::verify(Signature::parse($h['Signature']), 'post', '/users/ana/inbox', $headers, $json, Federation::keys()['public']); } catch (Throwable $e) { $ok2 = $e->getMessage(); }
    t('own signature verifies', $ok2, true);

    // A new post goes to followers once; the old one does not.
    $fake->sent = [];
    $new = Post::create(['user_id' => $owner->id, 'type' => 'status', 'slug' => 'ap-new-'.uniqid(), 'body' => "Hello fediverse\nsecond line", 'status' => 'published', 'published_at' => now()->addSecond()]);
    $new->forceFill(['published_at' => now()])->saveQuietly();
    Outbox::sweep(); Outbox::sweep();
    Outbox::flush(5);
    t('one create sent', count($fake->sent), 1);
    t('create type', $fake->sent[0]['activity']['type'] ?? null, 'Create');
    t('create object id', $fake->sent[0]['activity']['object']['id'] ?? null, url('/ap/posts/'.$new->id));
    t('create content keeps lines', str_contains($fake->sent[0]['activity']['object']['content'] ?? '', 'Hello fediverse<br'), true);
    t('old post not sent', $old->fresh()->federated_at, null);

    // Posts published long ago (an import) are never sent.
    $imported = Post::create(['user_id' => $owner->id, 'type' => 'status', 'slug' => 'ap-imp-'.uniqid(), 'body' => 'From 2019', 'status' => 'published', 'published_at' => now()->subYears(5)]);
    Outbox::sweep();
    t('old import not sent', DB::table('ap_deliveries')->count(), 0);

    // A scheduled post goes out only when it becomes visible.
    $later = Post::create(['user_id' => $owner->id, 'type' => 'status', 'slug' => 'ap-later-'.uniqid(), 'body' => 'Later', 'status' => 'published', 'published_at' => now()->addHour()]);
    Outbox::sweep();
    t('scheduled not yet', DB::table('ap_deliveries')->count(), 0);
    $later->forceFill(['published_at' => now()])->saveQuietly();
    Outbox::sweep();
    t('scheduled sent when due', DB::table('ap_deliveries')->count(), 1);
    Outbox::flush(5);

    // Edit and delete.
    $fake->sent = [];
    $new->refresh()->update(['body' => 'Hello fediverse, edited']);
    Outbox::processChanges(); Outbox::flush(5);
    t('update sent', $fake->sent[0]['activity']['type'] ?? null, 'Update');
    $id = $new->id;
    $fake->sent = [];
    $new->refresh()->deleteWithEverything();
    Outbox::processChanges(); Outbox::flush(5);
    t('delete sent', $fake->sent[0]['activity']['type'] ?? null, 'Delete');
    t('delete object', $fake->sent[0]['activity']['object']['id'] ?? null, url('/ap/posts/'.$id));

    // A failed delivery waits and is tried again.
    $fake->answer = 503;
    $fake->sent = [];
    Outbox::toFollowers(Federation::update($later->refresh()));
    Outbox::flush(5);
    $row = DB::table('ap_deliveries')->first();
    t('failed delivery kept', $row?->attempts, 1);
    t('retry later', $row && strtotime($row->next_attempt_at) > time(), true);
    DB::table('ap_deliveries')->delete();
    $fake->answer = 202;

    // Unfollow.
    $undo = ['@context' => 'https://www.w3.org/ns/activitystreams', 'id' => 'https://social.example/undo/1', 'type' => 'Undo', 'actor' => $ana, 'object' => $follow];
    Inbox::handle(signedPost($undo, $remotePrivate, $ana.'#main-key'));
    t('unfollowed', Follower::count(), 0);

    // Replies and likes are acknowledged but not taken in yet.
    t('like ignored', Inbox::handle(signedPost(['type' => 'Like', 'actor' => $ana, 'object' => url('/ap/posts/1'), 'id' => 'https://social.example/l/1'], $remotePrivate, $ana.'#main-key'))[0], 202);

    // A deleted account we never heard of: no lookups, just 202.
    t('unknown account delete', Inbox::handle(signedPost(['type' => 'Delete', 'actor' => 'https://gone.example/u/x', 'object' => 'https://gone.example/u/x', 'id' => 'https://gone.example/d'], $otherPrivate, 'https://gone.example/u/x#main-key'))[0], 202);

    // Turned off: nothing is sent.
    Setting::put('activitypub_enabled', false);
    t('off', Federation::enabled(), false);
} finally {
    DB::rollBack();
    Cache::flush();
}
echo "$ok passed, $bad failed\n";
exit($bad ? 1 : 0);
