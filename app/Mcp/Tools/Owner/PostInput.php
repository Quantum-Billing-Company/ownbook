<?php

namespace App\Mcp\Tools\Owner;

use App\Models\Post;
use App\Support\Uploads;
use Illuminate\Contracts\JsonSchema\JsonSchema;

/**
 * Validation rules, schema and input mapping shared by create_post and update_post.
 */
trait PostInput
{
    protected function postRules(): array
    {
        return [
            'type' => 'nullable|in:'.implode(',', Post::TYPES),
            'title' => 'nullable|string|max:200',
            'body' => 'nullable|string|max:500000',
            'body_format' => 'nullable|in:markdown,html',
            'link_url' => 'nullable|string|max:2048',
            'fetch_preview' => 'nullable|boolean',
            'images' => 'nullable|array|max:10',
            'images.*' => 'string',
            'image_base64' => 'nullable|string',
            'image_urls' => 'nullable|array|max:10',
            'image_urls.*' => 'string|max:2048',
            'media_urls' => 'nullable|array|max:10',
            'media_urls.*' => 'string|max:2048',
            'audio_base64' => 'nullable|string',
            'audio_name' => 'nullable|string|max:180',
            'files' => 'nullable|array|max:10',
            'files.*.name' => 'required_with:files|string|max:180',
            'files.*.base64' => 'required_with:files|string',
            'status' => 'nullable|in:published,draft',
            'publish_at' => 'nullable|date',
            'allow_comments' => 'nullable|boolean',
            'category' => 'nullable|string|max:100',
            'hashtags' => 'nullable|array|max:30',
            'hashtags.*' => 'string|max:60',
        ];
    }

    /**
     * Turn validated tool input into PostWriter input, keeping only the keys that were given.
     */
    protected function writerInput(array $data, array $given): array
    {
        $out = [];

        foreach (['type', 'title', 'body', 'body_format', 'link_url', 'status', 'publish_at', 'allow_comments', 'category', 'hashtags', 'fetch_preview'] as $key) {
            if (in_array($key, $given, true)) {
                $out[$key] = $data[$key] ?? null;
            }
        }

        $images = [];
        foreach (array_merge($data['images'] ?? [], ! empty($data['image_base64']) ? [$data['image_base64']] : []) as $i => $b64) {
            $images[] = ['binary' => Uploads::decodeBase64($b64, 'image'), 'name' => 'image-'.($i + 1)];
        }
        if ($images) {
            $out['images'] = $images;
        }

        // media_urls is the older name: pictures are copied, a video link becomes the post's link.
        $urls = array_merge($data['image_urls'] ?? [], $data['media_urls'] ?? []);
        $copy = [];
        foreach ($urls as $url) {
            if (\App\Support\Embed::isVideo($url) && empty($out['link_url'])) {
                $out['link_url'] = $url;
            } else {
                $copy[] = $url;
            }
        }
        if ($copy) {
            $out['image_urls'] = $copy;
        }

        if (! empty($data['audio_base64'])) {
            $out['audio'] = ['binary' => Uploads::decodeBase64($data['audio_base64'], 'audio'), 'name' => $data['audio_name'] ?? 'audio'];
        }

        if (! empty($data['files'])) {
            $out['files'] = array_map(fn ($f) => ['binary' => Uploads::decodeBase64($f['base64'], 'file'), 'name' => $f['name']], $data['files']);
        }

        return $out;
    }

    protected function postSchema(JsonSchema $schema): array
    {
        return [
            'type' => $schema->string()->enum(Post::TYPES)->description('Kind of post. Guessed from the content when left out.'),
            'title' => $schema->string()->max(200)->description('Title, mainly for articles.'),
            'body' => $schema->string()->description('Post text. Markdown by default; pass body_format "html" for a rich article.'),
            'body_format' => $schema->string()->enum(['markdown', 'html'])->description('markdown (default) or html. HTML may use p, h2-h4, b, i, u, s, blockquote, ul/ol/li, a, img, table, pre/code and <figure data-embed="VIDEO-OR-AUDIO-URL"></figure> to place a YouTube, Vimeo, SoundCloud, Spotify, TikTok, Facebook or similar player inside the text. Everything else is removed. Pictures from other sites are copied onto this site.'),
            'link_url' => $schema->string()->description('A web address to share. YouTube, Vimeo, Dailymotion, TikTok, Loom, Streamable, Twitch, Facebook videos and posts, Instagram, SoundCloud and Spotify links become players; other links get a preview card with the page\'s title, text and picture.'),
            'fetch_preview' => $schema->boolean()->description('Read the linked page for a preview card. Default: true.'),
            'images' => $schema->array()->items($schema->string())->description('Pictures to upload, base64 encoded (JPEG, PNG, GIF or WebP, up to 10 MB each, up to 10 per post).'),
            'image_base64' => $schema->string()->description('One picture to upload, base64 encoded (older single-picture field).'),
            'image_urls' => $schema->array()->items($schema->string())->description('Web addresses of pictures to copy onto the site.'),
            'media_urls' => $schema->array()->items($schema->string())->description('Older name for image_urls. A video address here becomes the post\'s link.'),
            'audio_base64' => $schema->string()->description('An audio file to attach, base64 encoded (MP3, M4A, AAC, OGG, Opus, WebM, WAV or FLAC, up to 25 MB).'),
            'audio_name' => $schema->string()->description('Name shown for the audio, e.g. "Episode 3.mp3".'),
            'files' => $schema->array()->items($schema->object(fn ($s) => [
                'name' => $s->string()->description('File name with its extension, e.g. "menu.pdf".')->required(),
                'base64' => $s->string()->description('File content, base64 encoded.')->required(),
            ]))->description('Documents to attach: PDF, TXT, CSV, MD, RTF, DOC/DOCX, XLS/XLSX, PPT/PPTX, ODT/ODS/ODP or EPUB, up to 20 MB each, up to 10 per post.'),
            'status' => $schema->string()->enum(['published', 'draft'])->description('Default: published.'),
            'publish_at' => $schema->string()->description('Optional future date and time (ISO 8601) to schedule the post.'),
            'allow_comments' => $schema->boolean()->description('Default: true.'),
            'category' => $schema->string()->description('Category name. Created if it does not exist.'),
            'hashtags' => $schema->array()->items($schema->string())->description('Hashtags, with or without #.'),
        ];
    }
}
