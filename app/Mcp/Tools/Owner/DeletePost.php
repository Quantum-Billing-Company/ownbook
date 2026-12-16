<?php

namespace App\Mcp\Tools\Owner;

use App\Mcp\Tools\BaseTool;
use App\Models\Post;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('delete_post')]
#[Description('Permanently delete a post with its comments and likes. Confirm with the owner first.')]
#[IsDestructive]
class DeletePost extends BaseTool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate(['id' => 'required|integer']);
        $post = Post::find($data['id']);

        if (! $post) {
            return $this->failure('Post not found.');
        }

        $post->likes()->delete();
        $post->delete();

        return $this->result(['ok' => true, 'message' => 'Post deleted.']);
    }

    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->integer()->description('Post id.')->required()];
    }
}
