<?php

namespace App\Mcp\Tools\Shared;

use App\Mcp\Tools\BaseTool;
use App\Models\Comment;
use App\Models\Post;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_post')]
#[Description('Get one post with its full text, pictures, audio, files, link preview, embedded player, hashtags and its published comments and replies (threaded). Pass the post id or its slug.')]
#[IsReadOnly]
class GetPost extends BaseTool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'post' => 'required',
        ]);

        $owner = $this->owner($request);
        $key = (string) $data['post'];
        $query = Post::with(['category', 'hashtags']);
        $post = ctype_digit($key) ? $query->find((int) $key) : $query->where('slug', $key)->first();

        if (! $post || (! $owner && ! $post->isPublished())) {
            return $this->failure('Post not found.');
        }

        $comments = $post->comments()
            ->whereNull('parent_id')
            ->where('status', Comment::APPROVED)
            ->with(['visitor', 'approvedReplies.visitor', 'approvedReplies.approvedReplies.visitor'])
            ->orderBy('id')
            ->limit(200)
            ->get();

        $result = $post->toSummary(true);
        $result['comments_list'] = $comments->map(fn (Comment $c) => $c->toSummary((bool) $owner, true))->all();

        if ($owner) {
            $result['comments_waiting'] = $post->comments()->whereIn('status', [Comment::PENDING, Comment::UNVERIFIED])->count();
            $result['stats'] = \App\Support\PostStats::forPost($post);
        }

        return $this->result($result);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'post' => $schema->string()->description('Post id (number) or slug.')->required(),
        ];
    }
}
