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
#[Description('React to a post for the user (like, love, care, haha, wow, sad or angry; one reaction per person, a new one replaces the old), like a comment, or remove the reaction with action "unlike". Pass their visitor_key if they have one so it counts once for them.')]
#[IsIdempotent]
class Like extends BaseTool
{
    public function handle(Request $request, SocialService $social): Response
    {
        $data = $request->validate([
            'target' => 'required|in:post,comment',
            'id' => 'required',
            'action' => 'nullable|in:like,unlike',
            'reaction' => 'nullable|in:'.implode(',', array_keys(\App\Support\Reactions::ALL)),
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

        $reaction = ($data['action'] ?? 'like') === 'unlike' ? null : ($data['reaction'] ?? 'like');
        $result = $social->react($item, $reaction, $data['visitor_key'] ?? null);

        return $result['ok'] ? $this->result($result) : $this->failure($result['message']);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'target' => $schema->string()->enum(['post', 'comment'])->description('What to like.')->required(),
            'id' => $schema->string()->description('Post id or slug, or comment id.')->required(),
            'action' => $schema->string()->enum(['like', 'unlike'])->description('Default: like. "unlike" removes the user\'s reaction.'),
            'reaction' => $schema->string()->enum(array_keys(\App\Support\Reactions::ALL))->description('For posts: like (default), love, care, haha, wow, sad or angry. Comments take only like.'),
            'visitor_key' => $schema->string()->description('The user\'s visitor key, if they have one for this site.'),
        ];
    }
}
