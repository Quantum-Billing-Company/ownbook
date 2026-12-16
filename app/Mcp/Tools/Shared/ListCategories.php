<?php

namespace App\Mcp\Tools\Shared;

use App\Mcp\Tools\BaseTool;
use App\Models\Category;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_categories')]
#[Description('List the site\'s categories (topics) with how many published posts each has.')]
#[IsReadOnly]
class ListCategories extends BaseTool
{
    public function handle(Request $request): Response
    {
        $categories = Category::withCount(['posts' => fn ($q) => $q->published()])->orderBy('name')->get();

        return $this->result([
            'categories' => $categories->map(fn ($c) => array_filter([
                'id' => $c->id,
                'name' => $c->name,
                'slug' => $c->slug,
                'description' => $c->description,
                'posts' => $c->posts_count,
                'url' => $c->url(),
            ], fn ($v) => $v !== null))->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
