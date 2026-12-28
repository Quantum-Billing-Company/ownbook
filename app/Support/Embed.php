<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * Turns links from known providers into players. Only these providers are embedded,
 * and only from IDs that are checked, so a pasted link can never inject its own code.
 */
class Embed
{
    /**
     * @return array{provider:string, kind:string, src:string, ratio?:string, height?:int}|null
     */
    public static function detect(?string $url): ?array
    {
        $url = trim((string) $url);
        if ($url === '' || ! preg_match('~^https?://~i', $url)) {
            return null;
        }

        $parts = parse_url($url);
        $host = strtolower(preg_replace('/^(www\.|m\.|mobile\.|web\.)/', '', $parts['host'] ?? ''));
        $path = $parts['path'] ?? '/';
        parse_str($parts['query'] ?? '', $query);

        $is = fn (string ...$domains) => in_array($host, $domains, true);

        // YouTube
        if ($is('youtube.com', 'music.youtube.com', 'youtube-nocookie.com')) {
            $id = null;
            if ($path === '/watch' && isset($query['v'])) {
                $id = $query['v'];
            } elseif (preg_match('~^/(?:shorts|embed|live|v)/([A-Za-z0-9_-]{6,20})~', $path, $m)) {
                $id = $m[1];
            }
            if (is_string($id) && preg_match('/^[A-Za-z0-9_-]{6,20}$/', $id)) {
                $vertical = str_starts_with($path, '/shorts/');

                return ['provider' => 'YouTube', 'kind' => 'video', 'src' => 'https://www.youtube-nocookie.com/embed/'.$id, 'ratio' => $vertical ? '9/16' : '16/9'];
            }
        }
        if ($is('youtu.be') && preg_match('~^/([A-Za-z0-9_-]{6,20})~', $path, $m)) {
            return ['provider' => 'YouTube', 'kind' => 'video', 'src' => 'https://www.youtube-nocookie.com/embed/'.$m[1], 'ratio' => '16/9'];
        }

        // Vimeo
        if ($is('vimeo.com', 'player.vimeo.com') && preg_match('~/(?:video/)?(\d{5,12})(?:/([a-f0-9]{6,20}))?~', $path, $m)) {
            return ['provider' => 'Vimeo', 'kind' => 'video', 'src' => 'https://player.vimeo.com/video/'.$m[1].(isset($m[2]) ? '?h='.$m[2] : ''), 'ratio' => '16/9'];
        }

        // Dailymotion
        if ($is('dailymotion.com') && preg_match('~^/(?:embed/)?video/([a-zA-Z0-9]{5,12})~', $path, $m)) {
            return ['provider' => 'Dailymotion', 'kind' => 'video', 'src' => 'https://www.dailymotion.com/embed/video/'.$m[1], 'ratio' => '16/9'];
        }
        if ($is('dai.ly') && preg_match('~^/([a-zA-Z0-9]{5,12})~', $path, $m)) {
            return ['provider' => 'Dailymotion', 'kind' => 'video', 'src' => 'https://www.dailymotion.com/embed/video/'.$m[1], 'ratio' => '16/9'];
        }

        // TikTok
        if ($is('tiktok.com') && preg_match('~/video/(\d{8,25})~', $path, $m)) {
            return ['provider' => 'TikTok', 'kind' => 'video', 'src' => 'https://www.tiktok.com/embed/v2/'.$m[1], 'height' => 740];
        }

        // Loom, Streamable
        if ($is('loom.com') && preg_match('~^/(?:share|embed)/([a-f0-9]{20,40})~', $path, $m)) {
            return ['provider' => 'Loom', 'kind' => 'video', 'src' => 'https://www.loom.com/embed/'.$m[1], 'ratio' => '16/9'];
        }
        if ($is('streamable.com') && preg_match('~^/(?:e/)?([a-z0-9]{4,12})$~i', $path, $m)) {
            return ['provider' => 'Streamable', 'kind' => 'video', 'src' => 'https://streamable.com/e/'.$m[1], 'ratio' => '16/9'];
        }

        // Twitch (needs this site's host name as "parent")
        if ($is('twitch.tv')) {
            $parent = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost';
            if (preg_match('~^/videos/(\d{5,15})~', $path, $m)) {
                return ['provider' => 'Twitch', 'kind' => 'video', 'src' => 'https://player.twitch.tv/?video='.$m[1].'&parent='.rawurlencode($parent).'&autoplay=false', 'ratio' => '16/9'];
            }
            if (preg_match('~^/([A-Za-z0-9_]{3,25})/?$~', $path, $m)) {
                return ['provider' => 'Twitch', 'kind' => 'video', 'src' => 'https://player.twitch.tv/?channel='.$m[1].'&parent='.rawurlencode($parent).'&autoplay=false', 'ratio' => '16/9'];
            }
        }

        // Facebook: videos and reels use the video player, other public posts use the post plugin.
        // Share links (/share/p/..., fb.watch/...) are not accepted by the players and are
        // resolved to the post's own address when a post is saved (see FacebookLink); until
        // then they get a plain link card instead of a player that says "no longer available".
        if ($is('facebook.com', 'fb.watch', 'fb.com')) {
            if (FacebookLink::needsResolving($url) || ! FacebookLink::isCanonical($url)) {
                return null;
            }
            $clean = FacebookLink::clean($url);
            if (preg_match('~/(videos|reel)/~', $path) || preg_match('~^/watch/?$~', $path)) {
                return ['provider' => 'Facebook', 'kind' => 'video', 'src' => 'https://www.facebook.com/plugins/video.php?href='.rawurlencode($clean).'&show_text=false', 'ratio' => '16/9', 'href' => $clean];
            }

            return ['provider' => 'Facebook', 'kind' => 'post', 'src' => 'https://www.facebook.com/plugins/post.php?href='.rawurlencode($clean).'&show_text=true&width=500', 'height' => 640, 'href' => $clean];
        }

        // Instagram
        if ($is('instagram.com') && preg_match('~^/(p|reel|tv)/([A-Za-z0-9_-]{5,20})~', $path, $m)) {
            return ['provider' => 'Instagram', 'kind' => 'post', 'src' => 'https://www.instagram.com/'.$m[1].'/'.$m[2].'/embed', 'height' => 720];
        }

        // SoundCloud
        if ($is('soundcloud.com', 'on.soundcloud.com') && preg_match('~^/[A-Za-z0-9_-]+(/[A-Za-z0-9_-]+)?(/sets/[A-Za-z0-9_-]+)?~', $path) && ! preg_match('~^/(you|discover|search|upload|stream|settings|messages|notifications)\b~', $path)) {
            $clean = 'https://'.($host === 'on.soundcloud.com' ? 'on.soundcloud.com' : 'soundcloud.com').$path;
            $isSet = str_contains($path, '/sets/') || substr_count(trim($path, '/'), '/') === 0;

            return ['provider' => 'SoundCloud', 'kind' => 'audio', 'src' => 'https://w.soundcloud.com/player/?url='.rawurlencode($clean).'&color=%231877f2&visual=false&show_comments=false', 'height' => $isSet ? 400 : 166];
        }

        // Spotify
        if ($is('open.spotify.com') && preg_match('~^/(?:intl-[a-z]{2}/)?(track|album|playlist|episode|show|artist)/([A-Za-z0-9]{10,30})~', $path, $m)) {
            return ['provider' => 'Spotify', 'kind' => 'audio', 'src' => 'https://open.spotify.com/embed/'.$m[1].'/'.$m[2], 'height' => in_array($m[1], ['track', 'episode'], true) ? 152 : 352];
        }

        // Direct media files
        if (preg_match('~\.(mp4|webm|ogv|mov)$~i', $path)) {
            return ['provider' => 'Video file', 'kind' => 'video-file', 'src' => $url, 'ratio' => '16/9'];
        }
        if (preg_match('~\.(mp3|m4a|ogg|oga|opus|wav|flac|aac)$~i', $path)) {
            return ['provider' => 'Audio file', 'kind' => 'audio-file', 'src' => $url];
        }

        return null;
    }

    public static function isVideo(?string $url): bool
    {
        $e = self::detect($url);

        return $e !== null && in_array($e['kind'], ['video', 'video-file'], true);
    }

    public static function html(array $embed): HtmlString
    {
        $src = e($embed['src']);
        $title = e($embed['provider']);

        if ($embed['kind'] === 'video-file') {
            return new HtmlString('<div class="embed" style="aspect-ratio:16/9"><video src="'.$src.'" controls preload="metadata"></video></div>');
        }

        if ($embed['kind'] === 'audio-file') {
            return new HtmlString('<audio class="audio" src="'.$src.'" controls preload="metadata"></audio>');
        }

        $style = isset($embed['height'])
            ? 'height:'.(int) $embed['height'].'px'
            : 'aspect-ratio:'.e($embed['ratio'] ?? '16/9');
        $class = isset($embed['height']) ? 'embed fixed' : 'embed';
        if (($embed['ratio'] ?? '') === '9/16') {
            $class .= ' vertical';
        }

        $open = ($embed['provider'] === 'Facebook' && ! empty($embed['href']))
            ? '<div class="meta embed-open"><a href="'.e($embed['href']).'" target="_blank" rel="nofollow noopener">'.e(__('Open on Facebook')).'</a> · '.e(__('it only shows here if the post is public.')).'</div>'
            : '';

        return new HtmlString('<div class="'.$class.'" style="'.$style.'"><iframe src="'.$src.'" title="'.$title.'" loading="lazy" allowfullscreen'
            .' allow="autoplay; clipboard-write; encrypted-media; picture-in-picture; fullscreen"'
            .' referrerpolicy="strict-origin-when-cross-origin"'
            .' sandbox="allow-scripts allow-same-origin allow-popups allow-presentation allow-forms"></iframe></div>'.$open);
    }
}
