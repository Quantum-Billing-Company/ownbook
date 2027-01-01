<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Models\Setting;
use App\Models\User;
use App\Support\ContentHash;
use App\Support\FacebookText;
use App\Support\PostWriter;
use App\Support\Uploads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Receives posts from the browser extension, one post per request.
 * Authenticated with the import token made on the dashboard (stored only as a hash).
 */
class ImportController extends Controller
{
    protected function authorised(Request $request): bool
    {
        $hash = (string) Setting::get('import_token_hash');
        $token = (string) $request->bearerToken();

        return $hash !== '' && $token !== '' && hash_equals($hash, hash('sha256', $token));
    }

    protected function denied(): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'The import token is not right. Make a new one on your site\'s dashboard and paste it into the extension.'], 401);
    }

    public function ping(Request $request): JsonResponse
    {
        if (! $this->authorised($request)) {
            return $this->denied();
        }

        return response()->json(['ok' => true, 'site' => Setting::get('site_title'), 'posts' => Post::count()]);
    }

    public function store(Request $request): JsonResponse
    {
        if (! $this->authorised($request)) {
            return $this->denied();
        }

        $data = $request->validate([
            'source_url' => 'required|url|max:191',
            'text' => 'nullable|string|max:100000',
            'images' => 'nullable|array|max:'.PostWriter::MAX_IMAGES,
            'images.*' => 'string',
            'link_url' => 'nullable|url|max:2048',
            'is_video' => 'nullable|boolean',
            'created_at' => 'nullable|date',
            'publish' => 'nullable|boolean',
        ]);

        if (Post::where('source_url', $data['source_url'])->exists()) {
            return response()->json(['ok' => true, 'skipped' => true, 'message' => 'Already imported.']);
        }

        // Facebook shows one post under different addresses on different visits, and the
        // owner may have written the same post here first. Same words: already here.
        $hash = ContentHash::of(FacebookText::clean($data['text'] ?? null));
        if ($hash !== null && ($same = Post::where('content_hash', $hash)->first())) {
            return response()->json(['ok' => true, 'skipped' => true, 'same_text' => true, 'post' => ['id' => $same->id, 'url' => $same->url()], 'message' => 'A post with the same words is already on the site.']);
        }

        $owner = User::where('is_owner', true)->orderBy('id')->firstOrFail();

        // Facebook videos cannot be copied (they stream in pieces), so the post shows Facebook's player.
        $link = $data['link_url'] ?? null;
        if (! empty($data['is_video']) && ! $link) {
            $link = $data['source_url'];
        }

        try {
            $images = [];
            foreach ($data['images'] ?? [] as $i => $b64) {
                $images[] = ['binary' => Uploads::decodeBase64($b64, 'picture'), 'name' => 'facebook-'.($i + 1)];
            }

            $publish = (bool) ($data['publish'] ?? false);
            $created = ! empty($data['created_at']) ? Carbon::parse($data['created_at']) : null;

            $writer = new PostWriter;
            $post = $writer->create($owner, [
                'body' => FacebookText::clean($data['text'] ?? null),
                'link_url' => $link,
                'images' => $images,
                'source_url' => $data['source_url'],
                'status' => $publish ? 'published' : 'draft',
                'published_at' => $created && $created->isPast() ? $created : null,
                'fetch_preview' => true,
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }

        return response()->json([
            'ok' => true,
            'post' => ['id' => $post->id, 'url' => $post->url(), 'status' => $post->status],
            'warnings' => $writer->warnings,
        ], 201);
    }
}
