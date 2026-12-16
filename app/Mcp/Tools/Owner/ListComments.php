<?php

namespace App\Mcp\Tools\Owner;

use App\Mcp\Tools\BaseTool;
use App\Models\Comment;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_comments')]
#[Description('List comments for moderation or replying, newest first. Status "waiting" means pending approval. Includes the commenter\'s email and phone for the owner only.')]
#[IsReadOnly]
class ListComments extends BaseTool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'status' => 'nullable|in:waiting,approved,pending,unverified,rejected,spam,all',
            'post_id' => 'nullable|integer',
            'unanswered_only' => 'nullable|boolean',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        $status = $data['status'] ?? 'waiting';
        $query = Comment::with(['visitor', 'post'])->latest('id');

        if ($status === 'waiting') {
            $query->where('status', Comment::PENDING);
        } elseif ($status !== 'all') {
            $query->where('status', $status);
        }

        if (! empty($data['post_id'])) {
            $query->where('post_id', $data['post_id']);
        }

        if (! empty($data['unanswered_only'])) {
            $query->whereNull('user_id')->whereDoesntHave('replies', fn ($q) => $q->whereNotNull('user_id'));
        }

        $perPage = $data['per_page'] ?? 25;
        $page = $data['page'] ?? 1;
        $total = (clone $query)->count();

        return $this->result([
            'total' => $total,
            'page' => $page,
            'has_more' => $page * $perPage < $total,
            'comments' => $query->forPage($page, $perPage)->get()
                ->map(fn (Comment $c) => $c->toSummary(true) + ['post_title' => $c->post?->title ?? $c->post?->excerpt(60)])
                ->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->enum(['waiting', 'approved', 'pending', 'unverified', 'rejected', 'spam', 'all'])
                ->description('Default: waiting (needs approval). "unverified" = waiting for the visitor to click their email link.'),
            'post_id' => $schema->integer()->description('Only comments on this post.'),
            'unanswered_only' => $schema->boolean()->description('Only visitor comments the owner has not replied to.'),
            'page' => $schema->integer()->min(1),
            'per_page' => $schema->integer()->min(1)->max(100)->description('Default 25.'),
        ];
    }
}
