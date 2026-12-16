<?php

namespace App\Mcp\Tools\Public;

use App\Mcp\Tools\BaseTool;
use App\Models\Post;
use App\Support\Client;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('share_post')]
#[Description('Get a post\'s link and ready-to-use share text, and count the share. Use it when the user wants to share or forward a post.')]
class SharePost extends BaseTool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate(['post' => 'required']);
        $key = (string) $data['post'];
        $post = ctype_digit($key) ? Post::find((int) $key) : Post::where('slug', $key)->first();

        if (! $post || ! $post->isPublished()) {
            return $this->failure('Post not found.');
        }

        $limitKey = 'share:'.$post->id.':'.Client::ipHash();
        if (! RateLimiter::tooManyAttempts($limitKey, 1)) {
            RateLimiter::hit($limitKey, 3600);
            $post->increment('shares_count');
        }

        return $this->result([
            'url' => $post->url(),
            'share_text' => trim(($post->title ? $post->title.' — ' : '').$post->excerpt(180)).' '.$post->url(),
            'shares' => $post->fresh()->shares_count,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'post' => $schema->string()->description('Post id or slug.')->required(),
        ];
    }
}
