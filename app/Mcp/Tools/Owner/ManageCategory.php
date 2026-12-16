<?php

namespace App\Mcp\Tools\Owner;

use App\Mcp\Tools\BaseTool;
use App\Models\Category;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('manage_category')]
#[Description('Create, rename, describe, merge or delete a category. Deleting or merging moves its posts (merge: into another category; delete: back to uncategorized).')]
class ManageCategory extends BaseTool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'action' => 'required|in:create,rename,describe,merge,delete',
            'category' => 'required|string|max:100',
            'new_name' => 'nullable|string|max:100',
            'description' => 'nullable|string|max:500',
            'merge_into' => 'nullable|string|max:100',
        ]);

        if ($data['action'] === 'create') {
            $category = Category::findOrCreateByName($data['category']);
            if (! empty($data['description'])) {
                $category->update(['description' => $data['description']]);
            }

            return $this->result(['ok' => true, 'category' => $category->only(['id', 'name', 'slug', 'description'])]);
        }

        $category = Category::where('slug', \App\Support\Slug::make($data['category']))->orWhere('name', $data['category'])->first();
        if (! $category) {
            return $this->failure('Category not found.');
        }

        switch ($data['action']) {
            case 'rename':
                if (empty($data['new_name'])) {
                    return $this->failure('new_name is required to rename.');
                }
                $slug = \App\Support\Slug::make($data['new_name']);
                if (Category::where('slug', $slug)->where('id', '!=', $category->id)->exists()) {
                    return $this->failure('Another category already has that name. Use merge instead.');
                }
                $category->update(['name' => $data['new_name'], 'slug' => $slug ?: $category->slug]);
                break;
            case 'describe':
                $category->update(['description' => $data['description'] ?? null]);
                break;
            case 'merge':
                if (empty($data['merge_into'])) {
                    return $this->failure('merge_into is required to merge.');
                }
                $target = Category::findOrCreateByName($data['merge_into']);
                if ($target->id === $category->id) {
                    return $this->failure('A category cannot be merged into itself.');
                }
                $category->posts()->update(['category_id' => $target->id]);
                $category->delete();

                return $this->result(['ok' => true, 'message' => "Merged into {$target->name}."]);
            case 'delete':
                $category->posts()->update(['category_id' => null, 'categorized_at' => null]);
                $category->delete();

                return $this->result(['ok' => true, 'message' => 'Category deleted; its posts are uncategorized again.']);
        }

        return $this->result(['ok' => true, 'category' => $category->fresh()->only(['id', 'name', 'slug', 'description'])]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'action' => $schema->string()->enum(['create', 'rename', 'describe', 'merge', 'delete'])->required(),
            'category' => $schema->string()->description('Category name or slug.')->required(),
            'new_name' => $schema->string()->description('For rename.'),
            'description' => $schema->string()->description('For create or describe.'),
            'merge_into' => $schema->string()->description('For merge: the category to move posts into.'),
        ];
    }
}
