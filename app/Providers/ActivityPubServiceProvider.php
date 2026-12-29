<?php

namespace App\Providers;

use App\Models\Attachment;
use App\Models\Post;
use App\Support\ActivityPub\Outbox;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Wires ActivityPub into the site: notices new, edited and deleted posts wherever they
 * were made (website, AI tools, extension), and sends to followers after each page has
 * been answered. See App\Support\ActivityPub\Outbox.
 */
class ActivityPubServiceProvider extends ServiceProvider
{
    /** Fields that change what followers see. */
    public const CONTENT_FIELDS = ['title', 'body', 'body_format', 'link_url', 'status', 'published_at'];

    public function boot(): void
    {
        $this->app['router']->pushMiddlewareToGroup('web', \App\Http\Middleware\ActivityPubNegotiation::class);
        RateLimiter::for('ap-inbox', fn (Request $request) => Limit::perMinute(300)->by($request->ip()));

        Post::created(fn () => Outbox::kick());
        Post::updated(function (Post $post) {
            if ($post->wasChanged(self::CONTENT_FIELDS)) {
                Outbox::postChanged($post->id);
            }
        });
        Post::deleted(fn (Post $post) => Outbox::postChanged($post->id, $post->federated_at !== null));
        Attachment::saved(fn (Attachment $a) => $a->post_id ? Outbox::postChanged((int) $a->post_id) : null);
        Attachment::deleted(fn (Attachment $a) => $a->post_id ? Outbox::postChanged((int) $a->post_id) : null);

        if (! $this->app->runningInConsole()) {
            // Runs after the response has gone to the visitor (PHP-FPM and LiteSpeed
            // finish the request first), so nobody waits for other servers.
            $this->app->terminating(fn () => Outbox::afterRequest());
        }
    }
}
