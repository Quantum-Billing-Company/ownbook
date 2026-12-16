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
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_uncategorized_posts')]
#[Description('List posts that have not been sorted yet, with their full text and the existing categories. Use it in the scheduled job, then call categorize_post for each one.')]
#[IsReadOnly]
class ListUncategorizedPosts extends BaseTool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate(['limit' => 'nullable|integer|min:1|max:50']);

        $posts = Post::with('hashtags')->uncategorized()->oldest('id')->limit($data['limit'] ?? 20)->get();

        return $this->result([
            'remaining' => Post::uncategorized()->count(),
            'existing_categories' => Category::orderBy('name')->pluck('name')->all(),
            'posts' => $posts->map(fn (Post $p) => array_filter([
                'id' => $p->id,
                'type' => $p->type,
                'title' => $p->title,
                'body' => $p->body,
                'link_url' => $p->link_url,
                'hashtags' => $p->hashtags->pluck('name')->all(),
                'status' => $p->status,
            ], fn ($v) => $v !== null))->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return ['limit' => $schema->integer()->min(1)->max(50)->description('How many (default 20).')];
    }
}
