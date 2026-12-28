<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Visitor extends Model
{
    protected $fillable = ['display_name', 'username', 'email', 'phone', 'key_hash', 'verified_at', 'is_blocked'];

    protected $hidden = ['key_hash'];

    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime',
            'is_blocked' => 'boolean',
        ];
    }

    /** The member account linked to this visitor, if they joined. */
    public function user(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(User::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    public static function hashKey(string $key): string
    {
        return hash_hmac('sha256', trim($key), (string) config('app.key'));
    }

    public static function findByKey(?string $key): ?self
    {
        if (! is_string($key) || trim($key) === '') {
            return null;
        }

        return static::where('key_hash', static::hashKey($key))->first();
    }

    /**
     * Issue a fresh visitor key. The plain key is only shown once.
     */
    public function issueKey(): string
    {
        $key = 'vk_'.Str::random(40);
        $this->forceFill(['key_hash' => static::hashKey($key)])->save();

        return $key;
    }

    public function publicName(): string
    {
        return $this->display_name ?: ($this->username ?: 'Visitor');
    }
}
