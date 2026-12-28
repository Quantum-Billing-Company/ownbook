<?php

namespace App\Mcp\Tools\Owner;

use App\Mcp\Tools\BaseTool;
use App\Models\Post;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('pin_post')]
#[Description('Pin a post to the sidebar of the site, move it to another place in the pinned list, or unpin it. Position 1 is the top; leave position out to add it at the end. Returns the pinned posts in order.')]
class PinPost extends BaseTool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'id' => 'required|integer',
            'pinned' => 'required|boolean',
            'position' => 'nullable|integer|min:1|max:100',
        ]);

        $post = Post::find($data['id']);
        if (! $post) {
            return $this->failure('Post not found.');
        }

        if ($data['pinned']) {
            $post->pinAt($data['position'] ?? null);
        } else {
            $post->unpin();
        }

        return $this->result([
            'ok' => true,
            'message' => $data['pinned'] ? 'Post pinned.' : 'Post unpinned.',
            'pinned' => Post::pinned()->get()->map(fn (Post $p) => [
                'position' => $p->pinned_order,
                'id' => $p->id,
                'title' => $p->title ?: $p->excerpt(80),
                'status' => $p->status,
            ])->values()->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Post id.')->required(),
            'pinned' => $schema->boolean()->description('true to pin or move it, false to unpin.')->required(),
            'position' => $schema->integer()->description('Place in the pinned list, 1 is the top.'),
        ];
    }
}
