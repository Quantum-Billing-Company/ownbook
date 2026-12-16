<?php

namespace App\Mcp\Tools\Owner;

use App\Mcp\Tools\BaseTool;
use App\Models\Comment;
use App\Models\Post;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('owner_comment')]
#[Description('Comment on a post as the site owner, or reply to a visitor\'s comment. Owner comments are published immediately and marked as the owner. Replying to a waiting comment also approves it.')]
class OwnerComment extends BaseTool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'body' => 'required|string|min:1|max:5000',
            'post_id' => 'required_without:reply_to_comment_id|nullable|integer',
            'reply_to_comment_id' => 'nullable|integer',
        ]);

        $parent = null;
        if (! empty($data['reply_to_comment_id'])) {
            $parent = Comment::find($data['reply_to_comment_id']);
            if (! $parent) {
                return $this->failure('Comment not found.');
            }
            if ($parent->status === Comment::PENDING) {
                $parent->update(['status' => Comment::APPROVED]);
            }
            $post = $parent->post;
        } else {
            $post = Post::find($data['post_id']);
        }

        if (! $post) {
            return $this->failure('Post not found.');
        }

        $user = $request->user();

        $comment = Comment::create([
            'post_id' => $post->id,
            'parent_id' => $parent?->id,
            'user_id' => $user->id,
            'author_name' => $user->name,
            'body' => $data['body'],
            'status' => Comment::APPROVED,
        ]);

        return $this->result([
            'ok' => true,
            'message' => $parent ? 'Reply published.' : 'Comment published.',
            'comment' => $comment->toSummary(true),
            'post_url' => $post->url(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'body' => $schema->string()->description('Comment text.')->required(),
            'post_id' => $schema->integer()->description('Post to comment on (not needed when replying).'),
            'reply_to_comment_id' => $schema->integer()->description('Comment to reply to.'),
        ];
    }
}
