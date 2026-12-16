<?php

namespace App\Mcp\Tools\Owner;

use App\Mcp\Tools\BaseTool;
use App\Support\PostWriter;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use InvalidArgumentException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('create_post')]
#[Description('Publish a new post as the site owner: a status, a rich article (body_format "html" with pictures, players and links inside the text), several pictures, an audio file, documents such as PDFs, or a shared link (videos and SoundCloud become players, other links get a preview card). New posts stay uncategorized unless you pass a category; the owner\'s scheduled job can sort them later with categorize_post.')]
class CreatePost extends BaseTool
{
    use PostInput;

    public function handle(Request $request): Response
    {
        $data = $request->validate($this->postRules() + [
            'source_url' => 'nullable|url|max:191',
        ]);

        try {
            $input = $this->writerInput($data, array_keys(array_filter($data, fn ($v) => $v !== null)));
            if (! empty($data['source_url'])) {
                $input['source_url'] = $data['source_url'];
            }
            $writer = new PostWriter;
            $post = $writer->create($request->user(), $input);
        } catch (InvalidArgumentException $e) {
            return $this->failure($e->getMessage());
        }

        return $this->result(array_filter([
            'ok' => true,
            'message' => $post->status === 'published' ? 'Post published.' : 'Draft saved.',
            'warnings' => $writer->warnings ?: null,
            'post' => $post->toSummary(),
        ]));
    }

    public function schema(JsonSchema $schema): array
    {
        return $this->postSchema($schema) + [
            'source_url' => $schema->string()->description('Where the post came from (for example its Facebook address). The same source_url is never imported twice.'),
        ];
    }
}
