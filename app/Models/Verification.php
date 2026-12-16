<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Verification extends Model
{
    protected $fillable = ['visitor_id', 'comment_id', 'requested_username', 'token_hash', 'expires_at', 'used_at'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    public function visitor(): BelongsTo
    {
        return $this->belongsTo(Visitor::class);
    }

    public function comment(): BelongsTo
    {
        return $this->belongsTo(Comment::class);
    }

    /**
     * @return array{0: Verification, 1: string} The record and the plain token for the link.
     */
    public static function issue(Visitor $visitor, ?Comment $comment, ?string $username): array
    {
        $token = Str::random(48);

        $record = static::create([
            'visitor_id' => $visitor->id,
            'comment_id' => $comment?->id,
            'requested_username' => $username,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(3),
        ]);

        return [$record, $token];
    }

    public static function findByToken(string $token): ?self
    {
        return static::where('token_hash', hash('sha256', $token))->first();
    }

    public function isUsable(): bool
    {
        return $this->used_at === null && $this->expires_at->isFuture();
    }
}
