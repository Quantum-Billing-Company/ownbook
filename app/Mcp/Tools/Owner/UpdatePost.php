<?php

namespace App\Mcp\Tools\Owner;

use App\Mcp\Tools\BaseTool;
use App\Models\Post;
use App\Support\PostWriter;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use InvalidArgumentException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('update_post')]
#[Description('Edit an existing post. Only the fields you pass are changed. Pictures and files you pass are added to the post; audio replaces its audio; remove_attachment_ids removes pictures, audio or files (get_post lists their ids). Use status to publish a draft or unpublish a post.')]
class UpdatePost extends BaseTool
{
    use PostInput;

    public function handle(Request $request): Response
    {
        $data = $request->validate(['id' => 'required|integer', 'remove_attachment_ids' => 'nullable|array', 'remove_attachment_ids.*' => 'integer'] + $this->postRules());

        $post = Post::find($data['id']);
        if (! $post) {
            return $this->failure('Post not found.');
        }

        $given = array_keys(array_filter($request->all(), fn ($v) => $v !== null));

        try {
            $writer = new PostWriter;
            $post = $writer->update($post, $this->writerInput($data, $given), $data['remove_attachment_ids'] ?? []);
        } catch (InvalidArgumentException $e) {
            return $this->failure($e->getMessage());
        }

        return $this->result(array_filter([
            'ok' => true,
            'message' => 'Post updated.',
            'warnings' => $writer->warnings ?: null,
            'post' => $post->toSummary(),
        ]));
    }

    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->integer()->description('Post id.')->required()]
            + $this->postSchema($schema)
            + ['remove_attachment_ids' => $schema->array()->items($schema->integer())->description('Ids of pictures, audio or files to remove.')];
    }
}
