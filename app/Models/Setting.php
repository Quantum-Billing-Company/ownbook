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
        'social_links' => ['string', ''],
        'site_icon' => ['string', ''],
        'site_locale' => ['string', 'en'],
        'text_direction' => ['string', 'auto'],
        'site_font' => ['string', 'zain'],
        'font_size' => ['string', '16'],
        'line_height' => ['string', '1.5'],
        'show_get_site_box' => ['bool', true],
        'sidebar_order' => ['string', ''],
        'show_source_link' => ['bool', true],
        // The Ownbook Reader list (App\Support\Directory): one-time proof hash|expiry, last request.
        'directory_proof' => ['string', ''],
        'directory_status' => ['string', ''],
        'directory_error' => ['string', ''],
        'directory_asked_at' => ['string', ''],
        // ActivityPub: Mastodon, Threads and other fediverse apps can follow the site.
        'activitypub_enabled' => ['bool', true],
        'activitypub_username' => ['string', ''],
        'activitypub_since' => ['string', ''],
        'activitypub_profile_hash' => ['string', ''],
    ];

    /** Settings the owner may change from the dashboard and the site_settings tool. */
    public const EDITABLE_FLAGS = ['comments_enabled', 'likes_enabled', 'moderate_unverified', 'moderate_all', 'require_email_for_comments', 'registration_enabled', 'show_get_site_box', 'show_source_link'];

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

    /**
     * The sidebar's sections in their default order, with their names. Each one is the view
     * site/sidebar/<key>.blade.php.
     */
    public const SIDEBAR = [
        'profile' => 'Your profile',
        'topics' => 'Topics',
        'pages' => 'Pages',
        'fediverse' => 'Follow on Mastodon',
        'pinned' => 'Pinned posts',
        'app' => 'Read this site in the app',
        'get-site' => 'Want a site like this?',
        'assistant' => 'Visit with your AI assistant',
        'description' => 'This site',
        'hashtags' => 'Hashtags',
        'links' => 'Links and languages',
    ];

    /**
     * Every sidebar section, in the owner's order. A section the saved order doesn't have
     * (added by an update) comes after the one it follows by default.
     *
     * @return list<string>
     */
    public static function sidebarOrder(): array
    {
        $default = array_keys(static::SIDEBAR);
        $order = array_values(array_unique(array_intersect(explode(',', (string) static::get('sidebar_order')), $default)));
        if ($order === []) {
            return $default;
        }
        foreach ($default as $i => $key) {
            if (! in_array($key, $order, true)) {
                array_splice($order, $i === 0 ? 0 : array_search($default[$i - 1], $order, true) + 1, 0, [$key]);
            }
        }

        return $order;
    }

    /** Save the order. Sections left out follow the ones given; an empty list is the default order. */
    public static function putSidebarOrder(array $keys): void
    {
        $keys = array_values(array_unique(array_intersect($keys, array_keys(static::SIDEBAR))));
        static::put('sidebar_order', $keys === [] ? '' : implode(',', array_merge($keys, array_diff(static::sidebarOrder(), $keys))));
    }

    /** Settings without the extension token's fingerprint. */
    public static function publicValues(): array
    {
        $values = static::all_values();
        unset($values['import_token_hash'], $values['directory_proof'], $values['activitypub_profile_hash']);

        return $values;
    }

    /** Social networks the owner can link to, with their labels. */
    public const SOCIAL = [
        'facebook' => 'Facebook', 'x' => 'X (Twitter)', 'instagram' => 'Instagram', 'linkedin' => 'LinkedIn',
        'youtube' => 'YouTube', 'tiktok' => 'TikTok', 'github' => 'GitHub', 'whatsapp' => 'WhatsApp',
        'telegram' => 'Telegram', 'snapchat' => 'Snapchat', 'threads' => 'Threads', 'website' => 'Website',
    ];

    /** The owner's social links that are filled in: network => address. */
    public static function socialLinks(): array
    {
        $links = json_decode((string) static::get('social_links'), true);

        return is_array($links) ? array_intersect_key(array_filter($links, 'is_string'), static::SOCIAL) : [];
    }

    /**
     * Save social links. Empty ones are removed. A WhatsApp phone number becomes a wa.me
     * link; addresses without http(s):// get https://. Returns the saved links.
     *
     * @throws \InvalidArgumentException
     */
    public static function putSocialLinks(array $input): array
    {
        $out = [];
        foreach (array_keys(static::SOCIAL) as $key) {
            $value = trim((string) ($input[$key] ?? ''));
            if ($value === '') {
                continue;
            }
            if ($key === 'whatsapp' && preg_match('/^\+?[\d\s\-()]{6,20}$/', $value)) {
                $value = 'https://wa.me/'.preg_replace('/\D/', '', $value);
            } elseif (! preg_match('~^https?://~i', $value)) {
                $value = 'https://'.ltrim($value, '/');
            }
            if (strlen($value) > 300 || ! filter_var($value, FILTER_VALIDATE_URL) || ! preg_match('~^https?://~i', $value)) {
                throw new \InvalidArgumentException(__('The :network link is not a web address.', ['network' => static::SOCIAL[$key]]));
            }
            $out[$key] = $value;
        }
        static::put('social_links', $out ? json_encode($out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '');

        return $out;
    }

    /**
     * The site icon's addresses by size (32, 180, 192), or the default Ownbook icon.
     *
     * @return array{custom:bool, 32:string, 180:string, 192:string, svg:?string}
     */
    public static function siteIcon(): array
    {
        $paths = json_decode((string) static::get('site_icon'), true);
        if (is_array($paths) && isset($paths[32], $paths[180], $paths[192])) {
            return ['custom' => true, 32 => asset($paths[32]), 180 => asset($paths[180]), 192 => asset($paths[192]), 'svg' => null];
        }

        return ['custom' => false, 32 => asset('favicon.ico'), 180 => asset('apple-touch-icon.png'), 192 => asset('apple-touch-icon.png'), 'svg' => asset('favicon.svg')];
    }

    /** Save a new site icon (null removes it and goes back to the default). */
    public static function putSiteIcon(?string $binary): void
    {
        $old = json_decode((string) static::get('site_icon'), true);
        $new = $binary === null ? null : \App\Support\Uploads::storeSiteIcon($binary);
        static::put('site_icon', $new ? json_encode($new, JSON_UNESCAPED_SLASHES) : '');
        foreach (is_array($old) ? $old : [] as $path) {
            if (is_string($path)) {
                \App\Support\Uploads::delete('public', $path);
            }
        }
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
