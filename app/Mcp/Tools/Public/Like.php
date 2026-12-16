<?php

namespace App\Mcp\Tools\Public;

use App\Mcp\Tools\BaseTool;
use App\Models\Comment;
use App\Models\Post;
use App\Support\SocialService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('like')]
#[Description('Like or unlike a post or a comment for the user. Pass their visitor_key if they have one so the like is counted once for them.')]
#[IsIdempotent]
class Like extends BaseTool
{
    public function handle(Request $request, SocialService $social): Response
    {
        $data = $request->validate([
            'target' => 'required|in:post,comment',
            'id' => 'required',
            'action' => 'nullable|in:like,unlike',
            'visitor_key' => 'nullable|string|max:100',
        ]);

        if ($data['target'] === 'post') {
            $key = (string) $data['id'];
            $item = ctype_digit($key) ? Post::find((int) $key) : Post::where('slug', $key)->first();
            if (! $item || ! $item->isPublished()) {
                return $this->failure('Post not found.');
            }
        } else {
            $item = Comment::where('status', Comment::APPROVED)->find((int) $data['id']);
            if (! $item || ! $item->post?->isPublished()) {
                return $this->failure('Comment not found.');
            }
        }

        $result = $social->toggleLike($item, ($data['action'] ?? 'like') === 'like', $data['visitor_key'] ?? null);

        return $result['ok'] ? $this->result($result) : $this->failure($result['message']);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'target' => $schema->string()->enum(['post', 'comment'])->description('What to like.')->required(),
            'id' => $schema->string()->description('Post id or slug, or comment id.')->required(),
            'action' => $schema->string()->enum(['like', 'unlike'])->description('Default: like.'),
            'visitor_key' => $schema->string()->description('The user\'s visitor key, if they have one for this site.'),
        ];
    }
}
