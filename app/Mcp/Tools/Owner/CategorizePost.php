<?php

namespace App\Mcp\Tools\Owner;

use App\Mcp\Tools\BaseTool;
use App\Models\Category;
use App\Models\Post;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('categorize_post')]
#[Description('Put a post in a category and set its hashtags. The category is created if it does not exist; prefer an existing one when it fits. This marks the post as sorted.')]
#[IsIdempotent]
class CategorizePost extends BaseTool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'id' => 'required|integer',
            'category' => 'required|string|min:1|max:100',
            'category_description' => 'nullable|string|max:500',
            'hashtags' => 'nullable|array|max:30',
            'hashtags.*' => 'string|max:60',
            'keep_existing_hashtags' => 'nullable|boolean',
        ]);

        $post = Post::with('hashtags')->find($data['id']);
        if (! $post) {
            return $this->failure('Post not found.');
        }

        $category = Category::findOrCreateByName($data['category']);
        if (! empty($data['category_description']) && ! $category->description) {
            $category->update(['description' => $data['category_description']]);
        }

        $post->category()->associate($category);
        $post->categorized_at = now();
        $post->save();

        $tags = $data['hashtags'] ?? [];
        if (! empty($data['keep_existing_hashtags'])) {
            $tags = array_merge($post->hashtags->pluck('name')->all(), $tags);
        }
        $post->syncHashtags($tags);

        return $this->result([
            'ok' => true,
            'post' => $post->fresh(['category', 'hashtags'])->toSummary(),
            'uncategorized_remaining' => Post::uncategorized()->count(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Post id.')->required(),
            'category' => $schema->string()->description('Category name.')->required(),
            'category_description' => $schema->string()->description('Short description, used only when the category is new.'),
            'hashtags' => $schema->array()->items($schema->string())->description('Hashtags for the post, with or without #.'),
            'keep_existing_hashtags' => $schema->boolean()->description('Add to the current hashtags instead of replacing them.'),
        ];
    }
}
