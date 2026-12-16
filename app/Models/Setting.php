<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    /**
     * Admin settings with their defaults and types.
     */
    public const DEFAULTS = [
        'site_title' => ['string', 'My Social Site'],
        'site_description' => ['string', 'A personal social site you can visit through your AI assistant.'],
        'comments_enabled' => ['bool', true],
        'likes_enabled' => ['bool', true],
        'moderate_unverified' => ['bool', true],
        'moderate_all' => ['bool', false],
        'require_email_for_comments' => ['bool', false],
        'registration_enabled' => ['bool', true],
        'import_token_hash' => ['string', ''],
        'import_token_hint' => ['string', ''],
    ];

    /** Settings the owner may change from the dashboard and the site_settings tool. */
    public const EDITABLE_FLAGS = ['comments_enabled', 'likes_enabled', 'moderate_unverified', 'moderate_all', 'require_email_for_comments', 'registration_enabled'];

    public static function all_values(): array
    {
        $stored = Cache::rememberForever('site_settings', fn () => static::query()->pluck('value', 'key')->all());

        $out = [];
        foreach (static::DEFAULTS as $key => [$type, $default]) {
            $value = array_key_exists($key, $stored) ? $stored[$key] : $default;
            $out[$key] = $type === 'bool' ? filter_var($value, FILTER_VALIDATE_BOOLEAN) : (string) $value;
        }

        return $out;
    }

    /** Settings without the extension token's fingerprint. */
    public static function publicValues(): array
    {
        $values = static::all_values();
        unset($values['import_token_hash']);

        return $values;
    }

    public static function get(string $key): mixed
    {
        return static::all_values()[$key] ?? null;
    }

    public static function put(string $key, mixed $value): void
    {
        if (! array_key_exists($key, static::DEFAULTS)) {
            return;
        }

        if (static::DEFAULTS[$key][0] === 'bool') {
            $value = filter_var($value, FILTER_VALIDATE_BOOLEAN) ? '1' : '0';
        }

        static::updateOrCreate(['key' => $key], ['value' => (string) $value]);
        Cache::forget('site_settings');
    }
}
