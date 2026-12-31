<?php

namespace App\Mcp\Tools\Owner;

use App\Mcp\Tools\BaseTool;
use App\Models\Page;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('save_page')]
#[Description('Create a page (like About, Contact or Projects) or, with an id, edit an existing one. Only the fields you pass are changed when editing. Page text is Markdown, or HTML with body_format "html". Pages can be linked in the header, the sidebar and the footer. For legal pages (privacy policy, terms), ask the owner for the facts and never invent them.')]
class SavePage extends BaseTool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'id' => 'nullable|integer',
            'title' => 'required_without:id|nullable|string|max:200',
            'body' => 'nullable|string|max:200000',
            'body_format' => 'nullable|in:markdown,html',
            'slug' => 'nullable|string|max:100',
            'published' => 'nullable|boolean',
            'show_in_menu' => 'nullable|boolean',
            'show_in_sidebar' => 'nullable|boolean',
            'show_in_footer' => 'nullable|boolean',
            'sort_order' => 'nullable|integer',
        ]);

        $page = ! empty($data['id']) ? Page::find($data['id']) : new Page(['is_published' => true, 'show_in_menu' => true]);
        if (! $page) {
            return $this->failure('Page not found.');
        }

        $creating = ! $page->exists;

        if ($request->get('title') !== null) {
            $page->title = $data['title'];
        }
        if ($request->get('body') !== null) {
            $page->setBody($data['body'], $data['body_format'] ?? $page->body_format ?? 'markdown');
        }
        if (! empty($data['slug']) || $creating) {
            $page->slug = Page::uniqueSlug($data['slug'] ?? $page->title, $page->id);
        }
        foreach (['published' => 'is_published', 'show_in_menu' => 'show_in_menu', 'show_in_sidebar' => 'show_in_sidebar', 'show_in_footer' => 'show_in_footer', 'sort_order' => 'sort_order'] as $in => $column) {
            if ($request->get($in) !== null) {
                $page->{$column} = $data[$in];
            }
        }

        $page->save();

        return $this->result([
            'ok' => true,
            'message' => $creating ? 'Page created.' : 'Page updated.',
            'page' => $page->toSummary(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Page id, to edit an existing page. Leave out to create one.'),
            'title' => $schema->string()->max(200)->description('Required when creating.'),
            'body' => $schema->string()->description('Page content, in Markdown or HTML (see body_format).'),
            'body_format' => $schema->string()->enum(['markdown', 'html'])->description('Format of body. Default: the page\'s current format, markdown for a new page. HTML may use headings, lists, links, pictures, tables, div/section/span with inline styles, and <figure data-embed="VIDEO-URL"></figure> for a player. Scripts and forms are removed; pictures from other sites are copied onto this site.'),
            'slug' => $schema->string()->description('Web address part, e.g. "about". Made from the title when left out.'),
            'published' => $schema->boolean()->description('Default: true.'),
            'show_in_menu' => $schema->boolean()->description('Link it in the header. Default: true.'),
            'show_in_sidebar' => $schema->boolean()->description('Link it in the sidebar. Default: false.'),
            'show_in_footer' => $schema->boolean()->description('Link it in the footer, as is usual for a privacy policy or terms. Default: false.'),
            'sort_order' => $schema->integer()->description('Position among the links, lower first. A new page goes last.'),
        ];
    }
}
