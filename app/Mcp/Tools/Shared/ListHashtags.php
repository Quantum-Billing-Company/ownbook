<?php

namespace App\Mcp\Tools\Shared;

use App\Mcp\Tools\BaseTool;
use App\Models\Hashtag;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_hashtags')]
#[Description('List hashtags used on the site, most used first.')]
#[IsReadOnly]
class ListHashtags extends BaseTool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate(['limit' => 'nullable|integer|min:1|max:200']);

        $tags = Hashtag::withCount(['posts' => fn ($q) => $q->published()])
            ->orderByDesc('posts_count')->orderBy('name')
            ->limit($data['limit'] ?? 50)->get()
            ->filter(fn ($h) => $h->posts_count > 0 || $this->owner($request));

        return $this->result([
            'hashtags' => $tags->map(fn ($h) => ['tag' => '#'.$h->name, 'posts' => $h->posts_count])->values()->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'limit' => $schema->integer()->min(1)->max(200)->description('How many to return (default 50).'),
        ];
    }
}
