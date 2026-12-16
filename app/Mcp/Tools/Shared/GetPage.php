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

#[Name('get_page')]
#[Description('Get one page\'s full content by id or slug.')]
#[IsReadOnly]
class GetPage extends BaseTool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate(['page' => 'required']);
        $key = (string) $data['page'];
        $page = ctype_digit($key) ? Page::find((int) $key) : Page::where('slug', $key)->first();

        if (! $page || (! $page->is_published && ! $this->owner($request))) {
            return $this->failure('Page not found.');
        }

        return $this->result($page->toSummary(true));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'page' => $schema->string()->description('Page id (number) or slug.')->required(),
        ];
    }
}
