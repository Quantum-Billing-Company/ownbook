<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * An owner API key for /mcp/owner (Authorization: Bearer obk_...). Only a keyed hash is
 * stored; the key itself is shown once when it is made.
 */
class ApiKey extends Model
{
    public const PREFIX = 'obk_';

    protected $fillable = ['user_id', 'name', 'key_hash', 'hint', 'last_used_at', 'expires_at'];

    protected $hidden = ['key_hash'];

    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function hashKey(string $key): string
    {
        return hash_hmac('sha256', trim($key), (string) config('app.key'));
    }

    /**
     * Make a key. Returns [the saved key, the plain key to show once].
     *
     * @return array{0: self, 1: string}
     */
    public static function issue(User $user, string $name, ?int $days = null): array
    {
        $plain = self::PREFIX.Str::random(48);
        $key = static::create([
            'user_id' => $user->id,
            'name' => trim($name) !== '' ? trim($name) : 'API key',
            'key_hash' => static::hashKey($plain),
            'hint' => substr($plain, 0, 8).'…'.substr($plain, -4),
            'expires_at' => $days ? now()->addDays($days) : null,
        ]);

        return [$key, $plain];
    }

    /** The owner a key belongs to, if the key is real, not expired and its user is still the owner. */
    public static function ownerFor(?string $plain): ?User
    {
        if (! is_string($plain) || ! str_starts_with($plain, self::PREFIX) || strlen($plain) > 200) {
            return null;
        }
        $key = static::where('key_hash', static::hashKey($plain))->first();
        if (! $key || $key->isExpired()) {
            return null;
        }
        $user = $key->user;
        if (! $user || ! $user->is_owner || $user->is_blocked) {
            return null;
        }
        if (! $key->last_used_at || $key->last_used_at->lt(now()->subMinute())) {
            $key->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        return $user;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
