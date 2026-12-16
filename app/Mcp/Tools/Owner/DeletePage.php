<?php

namespace App\Mcp\Tools\Owner;

use App\Mcp\Tools\BaseTool;
use App\Models\Page;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('delete_page')]
#[Description('Permanently delete a page. Confirm with the owner first.')]
#[IsDestructive]
class DeletePage extends BaseTool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate(['id' => 'required|integer']);
        $page = Page::find($data['id']);

        if (! $page) {
            return $this->failure('Page not found.');
        }

        $page->delete();

        return $this->result(['ok' => true, 'message' => 'Page deleted.']);
    }

    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->integer()->description('Page id.')->required()];
    }
}
