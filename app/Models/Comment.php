<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Comment extends Model
{
    public const APPROVED = 'approved';

    public const PENDING = 'pending';

    public const UNVERIFIED = 'unverified';

    public const REJECTED = 'rejected';

    public const SPAM = 'spam';

    public const STATUSES = [self::APPROVED, self::PENDING, self::UNVERIFIED, self::REJECTED, self::SPAM];

    protected $fillable = [
        'post_id', 'parent_id', 'visitor_id', 'user_id', 'author_name', 'body', 'status', 'ip_hash', 'client_name',
    ];

    protected static function booted(): void
    {
        $recount = function (Comment $comment) {
            $comment->post?->recountComments();
        };

        static::saved($recount);
        static::deleted($recount);
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Comment::class, 'parent_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(Comment::class, 'parent_id');
    }

    public function approvedReplies(): HasMany
    {
        return $this->hasMany(Comment::class, 'parent_id')->where('status', self::APPROVED)->orderBy('id');
    }

    public function visitor(): BelongsTo
    {
        return $this->belongsTo(Visitor::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function likes(): MorphMany
    {
        return $this->morphMany(Like::class, 'likeable');
    }

    /**
     * Delete the comment, its replies and their likes.
     */
    public function deleteWithReplies(): void
    {
        $ids = $this->replies()->pluck('id')->push($this->id);
        Like::where('likeable_type', $this->getMorphClass())->whereIn('likeable_id', $ids)->delete();
        $this->replies()->get()->each->delete();
        $this->delete();
    }

    /**
     * The owner can delete any comment; a member can delete their own.
     */
    public function canBeDeletedBy(?User $user): bool
    {
        if (! $user || $user->is_blocked) {
            return false;
        }

        return $user->is_owner || ($user->visitor_id && $this->visitor_id === $user->visitor_id);
    }

    /** The author's profile picture: the owner's, or the member's who wrote it. */
    public function avatarUrl(): ?string
    {
        if ($this->user_id) {
            return $this->user?->avatarUrl();
        }

        return $this->visitor?->user?->avatarUrl();
    }

    public function isByOwner(): bool
    {
        return $this->user_id !== null;
    }

    public function isVerifiedVisitor(): bool
    {
        return $this->visitor?->isVerified() ?? false;
    }

    public function toSummary(bool $forOwner = false, bool $withReplies = false): array
    {
        $data = [
            'id' => $this->id,
            'post_id' => $this->post_id,
            'reply_to' => $this->parent_id,
            'author' => $this->author_name,
            'author_badge' => $this->isByOwner() ? 'owner' : ($this->isVerifiedVisitor() ? 'verified' : 'unverified'),
            'username' => $this->visitor?->isVerified() ? $this->visitor->username : null,
            'body' => $this->body,
            'likes' => $this->likes_count,
            'created_at' => $this->created_at?->toIso8601String(),
        ];

        if ($forOwner) {
            $data['status'] = $this->status;
            $data['email'] = $this->visitor?->email;
            $data['phone'] = $this->visitor?->phone;
            $data['via'] = $this->client_name;
        }

        if ($withReplies) {
            $data['replies'] = $this->approvedReplies->map(fn (Comment $c) => $c->toSummary($forOwner, true))->all();
        }

        return array_filter($data, fn ($v) => $v !== null);
    }
}
