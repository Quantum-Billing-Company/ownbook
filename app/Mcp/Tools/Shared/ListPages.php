<?php

namespace App\Mcp\Tools\Shared;

use App\Mcp\Tools\BaseTool;
use App\Models\Page;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_pages')]
#[Description('List the site\'s pages (like About or Contact).')]
#[IsReadOnly]
class ListPages extends BaseTool
{
    public function handle(Request $request): Response
    {
        $pages = Page::query()
            ->when(! $this->owner($request), fn ($q) => $q->where('is_published', true))
            ->orderBy('sort_order')->orderBy('title')->get();

        return $this->result(['pages' => $pages->map(fn (Page $p) => $p->toSummary())->all()]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
