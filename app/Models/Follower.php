<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Someone on Mastodon, Threads or another fediverse site who follows this site. */
class Follower extends Model
{
    protected $table = 'ap_followers';

    protected $fillable = ['actor_hash', 'actor', 'inbox', 'shared_inbox', 'username', 'domain', 'name', 'url', 'avatar', 'follow_id'];

    public static function hashFor(string $actor): string
    {
        return hash('sha256', $actor);
    }

    public static function findActor(string $actor): ?self
    {
        return static::where('actor_hash', static::hashFor($actor))->first();
    }

    /** @username@server, as fediverse apps show it. */
    public function handle(): string
    {
        return '@'.($this->username ?: 'unknown').'@'.$this->domain;
    }

    public function profileUrl(): string
    {
        return $this->url ?: $this->actor;
    }

    /** Where to deliver: the server's shared inbox when it has one (one delivery per server). */
    public function deliveryInbox(): string
    {
        return $this->shared_inbox ?: $this->inbox;
    }
}
