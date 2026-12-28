<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;

class User extends Authenticatable implements OAuthenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'is_owner', 'is_blocked', 'visitor_id', 'avatar_path'];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_owner' => 'boolean',
            'is_blocked' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_last_step' => 'integer',
        ];
    }

    public function visitor(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Visitor::class);
    }

    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null && filled($this->two_factor_secret);
    }

    /**
     * Use one recovery code (each works once).
     */
    public function useRecoveryCode(string $code): bool
    {
        $code = strtolower(trim($code));
        $codes = $this->two_factor_recovery_codes ?? [];

        foreach ($codes as $i => $stored) {
            if (hash_equals($stored, $code)) {
                unset($codes[$i]);
                $this->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();

                return true;
            }
        }

        return false;
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function avatarUrl(): ?string
    {
        return $this->avatar_path ? asset($this->avatar_path) : null;
    }

    /** Store a new profile picture and remove the old one. */
    public function setAvatar(string $binary): void
    {
        $path = \App\Support\Uploads::storeAvatar($binary);
        $old = $this->avatar_path;
        $this->forceFill(['avatar_path' => $path])->save();
        if ($old) {
            \App\Support\Uploads::delete('public', $old);
        }
    }

    public function removeAvatar(): void
    {
        if ($this->avatar_path) {
            \App\Support\Uploads::delete('public', $this->avatar_path);
            $this->forceFill(['avatar_path' => null])->save();
        }
    }

    /** The site owner (the first owner account). */
    public static function owner(): ?self
    {
        return static::where('is_owner', true)->orderBy('id')->first();
    }
}
