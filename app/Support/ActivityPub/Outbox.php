<?php

namespace App\Support\ActivityPub;

use App\Models\Follower;
use App\Models\Post;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Sending posts to followers on shared hosting, with no queue worker and no cron:
 * activities wait in the ap_deliveries table and go out after a page has been sent
 * to its visitor (any visit, or a follow arriving, starts the next round). Failed
 * deliveries are tried again later, up to about two days.
 *
 * New posts are found by a sweep rather than at the moment they are saved, so
 * scheduled posts go out when they become visible, whichever way they were made.
 * Posts published more than two days before they appear, such as old Facebook
 * posts copied by the extension, are never sent: followers would see them as new.
 */
class Outbox
{
    /** Minutes to wait before each new try. */
    public const BACKOFF = [1, 5, 30, 120, 360, 720, 1440];

    protected static bool $kicked = false;

    /** @var array<int, bool> post id => was it sent to the fediverse (for deletes) */
    protected static array $changed = [];

    /** Run the sweep and deliveries after this request, without waiting for the minute. */
    public static function kick(): void
    {
        static::$kicked = true;
    }

    /** A post was edited, unpublished or deleted in this request. */
    public static function postChanged(int $postId, bool $deletedAndSent = false): void
    {
        static::$changed[$postId] = (static::$changed[$postId] ?? false) || $deletedAndSent;
        static::$kicked = true;
    }

    /**
     * @param  list<string>  $inboxes
     */
    public static function enqueue(array $activity, array $inboxes): int
    {
        $json = json_encode($activity, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $rows = [];
        foreach (array_unique(array_filter($inboxes)) as $inbox) {
            $rows[] = ['inbox' => $inbox, 'activity' => $json, 'attempts' => 0, 'next_attempt_at' => now(), 'created_at' => now(), 'updated_at' => now()];
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('ap_deliveries')->insert($chunk);
        }

        return count($rows);
    }

    /** @return list<string> one inbox per server where possible */
    public static function followerInboxes(): array
    {
        return Follower::query()->get(['inbox', 'shared_inbox'])
            ->map(fn (Follower $f) => $f->deliveryInbox())
            ->unique()->values()->all();
    }

    public static function toFollowers(array $activity): int
    {
        $inboxes = static::followerInboxes();

        return $inboxes === [] ? 0 : static::enqueue($activity, $inboxes);
    }

    /**
     * Called after every web request has been answered (see ActivityPubServiceProvider).
     * Cheap when there is nothing to do: at most a few queries once a minute.
     */
    public static function afterRequest(): void
    {
        if (! Federation::enabled()) {
            static::$changed = [];

            return;
        }
        $kicked = static::$kicked;
        static::$kicked = false;
        if (! $kicked && ! Cache::add('ap-outbox-tick', 1, 60)) {
            return;
        }

        try {
            static::processChanges();
            static::sweep();
            static::profileChanged();
            static::flush(20);
        } catch (\Throwable $e) {
            // Never break a page for this; the next request tries again.
            Log::warning('ActivityPub: '.$e->getMessage());
        }
    }

    /** Edits and deletes of posts that followers already have. */
    public static function processChanges(): int
    {
        $changes = static::$changed;
        static::$changed = [];
        $n = 0;
        foreach ($changes as $id => $deletedAndSent) {
            $post = Post::find($id);
            if (! $post) {
                if ($deletedAndSent) {
                    $n += static::toFollowers(Federation::delete($id));
                }

                continue;
            }
            if ($post->federated_at === null) {
                continue;
            }
            if (Federation::isFederatable($post)) {
                $n += static::toFollowers(Federation::update($post));
            } else {
                // Back to a draft or moved to the future: take it off followers' feeds.
                $n += static::toFollowers(Federation::delete($post->id));
                DB::table('posts')->where('id', $post->id)->update(['federated_at' => null]);
            }
        }

        return $n;
    }

    /** Send new posts that have become visible. */
    public static function sweep(): int
    {
        $since = (string) Setting::get('activitypub_since');
        if ($since === '') {
            // The first time: only posts from now on, never the ones already on the site.
            Setting::put('activitypub_since', now()->toIso8601String());

            return 0;
        }
        $from = max(strtotime($since) ?: time(), time() - Federation::FRESH_HOURS * 3600);

        $posts = Post::published()
            ->whereNull('federated_at')
            ->where('published_at', '>=', date('Y-m-d H:i:s', $from))
            ->orderBy('published_at')->limit(20)->get();

        $n = 0;
        foreach ($posts as $post) {
            // Mark first, so two requests at the same moment never send it twice.
            $claimed = DB::table('posts')->where('id', $post->id)->whereNull('federated_at')->update(['federated_at' => now()]);
            if ($claimed === 1) {
                $post->federated_at = now();
                $n += static::toFollowers(Federation::create($post));
            }
        }

        return $n;
    }

    /** The owner's name, picture or About text changed: send the new profile. */
    public static function profileChanged(): int
    {
        $actor = Federation::actor();
        $hash = hash('sha256', json_encode([$actor['preferredUsername'], $actor['name'], $actor['summary'], $actor['icon'], $actor['attachment']]));
        $old = (string) Setting::get('activitypub_profile_hash');
        if ($old === $hash) {
            return 0;
        }
        Setting::put('activitypub_profile_hash', $hash);

        return $old === '' ? 0 : static::toFollowers(Federation::updateActor());
    }

    /**
     * Send waiting deliveries, for at most $seconds. Only one request does this at a time.
     *
     * @return array{sent:int, failed:int}
     */
    public static function flush(int $seconds = 20): array
    {
        $done = ['sent' => 0, 'failed' => 0];
        $lock = Cache::lock('ap-outbox-flush', $seconds + 30);
        if (! $lock->get()) {
            return $done;
        }

        try {
            @set_time_limit($seconds + 30);
            ignore_user_abort(true);
            $until = microtime(true) + $seconds;
            $transport = Transport::instance();
            $deadHosts = [];

            while (microtime(true) < $until) {
                $rows = DB::table('ap_deliveries')->where('next_attempt_at', '<=', now())->orderBy('id')->limit(25)->get();
                if ($rows->isEmpty()) {
                    break;
                }
                foreach ($rows as $row) {
                    if (microtime(true) >= $until) {
                        break 2;
                    }
                    $host = (string) parse_url($row->inbox, PHP_URL_HOST);
                    $status = 0;
                    $error = '';
                    if (isset($deadHosts[$host])) {
                        $error = $deadHosts[$host];
                    } else {
                        try {
                            $res = $transport->post($row->inbox, $row->activity);
                            $status = $res['status'];
                            $error = 'HTTP '.$status;
                        } catch (\Throwable $e) {
                            $error = mb_substr($e->getMessage(), 0, 150);
                        }
                    }

                    if ($status >= 200 && $status < 300) {
                        DB::table('ap_deliveries')->where('id', $row->id)->delete();
                        $done['sent']++;

                        continue;
                    }
                    $done['failed']++;
                    if ($status === 0 && ! isset($deadHosts[$host])) {
                        // Unreachable: skip the server's other deliveries this round.
                        $deadHosts[$host] = $error;
                    }

                    $attempts = $row->attempts + 1;
                    $permanent = $status >= 400 && $status < 500 && ! in_array($status, [401, 408, 429], true);
                    if ($status === 410 || $status === 404) {
                        // The person (or their inbox) is gone.
                        Follower::where('inbox', $row->inbox)->delete();
                    }
                    if ($permanent || $attempts > count(self::BACKOFF)) {
                        DB::table('ap_deliveries')->where('id', $row->id)->delete();
                    } else {
                        DB::table('ap_deliveries')->where('id', $row->id)->update([
                            'attempts' => $attempts,
                            'next_attempt_at' => now()->addMinutes(self::BACKOFF[$attempts - 1]),
                            'last_error' => mb_substr($error, 0, 190),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }
        } finally {
            $lock->release();
        }

        return $done;
    }

    public static function waiting(): int
    {
        return DB::table('ap_deliveries')->count();
    }
}
