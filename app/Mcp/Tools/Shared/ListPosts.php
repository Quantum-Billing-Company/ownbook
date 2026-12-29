<?php

namespace App\Mcp\Tools\Shared;

use App\Mcp\Tools\BaseTool;
use App\Models\Hashtag;
use App\Models\Post;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_posts')]
#[Description('List posts, newest first. Filter by category, hashtag, post type or a search text matching the user\'s interests. Returns short excerpts; use get_post for the full post and its comments.')]
#[IsReadOnly]
class ListPosts extends BaseTool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'category' => 'nullable|string|max:100',
            'hashtag' => 'nullable|string|max:100',
            'search' => 'nullable|string|max:200',
            'type' => 'nullable|string|in:'.implode(',', Post::TYPES),
            'status' => 'nullable|string|in:published,draft,all',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:50',
        ]);

        $owner = $this->owner($request);
        $query = Post::with(['category', 'hashtags'])->latest('published_at')->latest('id');

        $status = $owner ? ($data['status'] ?? 'all') : 'published';
        if ($status === 'published') {
            $query->published();
        } elseif ($status === 'draft') {
            $query->where('status', 'draft');
        }

        if (! empty($data['category'])) {
            $category = $data['category'];
            $query->whereHas('category', fn ($q) => $q->where('slug', \App\Support\Slug::make($category))->orWhere('name', $category));
        }

        if (! empty($data['hashtag'])) {
            $tag = Hashtag::normalize($data['hashtag']);
            $query->whereHas('hashtags', fn ($q) => $q->where('name', $tag));
        }

        if (! empty($data['type'])) {
            $query->where('type', $data['type']);
        }

        if (! empty($data['search'])) {
            $words = array_slice(preg_split('/\s+/u', trim($data['search'])) ?: [], 0, 8);
            $query->where(function ($q) use ($words) {
                foreach ($words as $word) {
                    $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $word).'%';
                    $q->orWhere('title', 'like', $like)
                        ->orWhere('body', 'like', $like)
                        ->orWhereHas('hashtags', fn ($h) => $h->where('name', 'like', Hashtag::normalize($word).'%'))
                        ->orWhereHas('category', fn ($c) => $c->where('name', 'like', $like));
                }
            });
        }

        $perPage = $data['per_page'] ?? 10;
        $page = $data['page'] ?? 1;
        $total = (clone $query)->count();
        $posts = $query->forPage($page, $perPage)->get();

        return $this->result([
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'has_more' => $page * $perPage < $total,
            'posts' => $posts->map(fn (Post $p) => $p->toSummary() + ($owner ? ['views' => (int) $p->views_count] : []))->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'category' => $schema->string()->description('Category name or slug.'),
            'hashtag' => $schema->string()->description('Hashtag, with or without #.'),
            'search' => $schema->string()->description('Words to look for in titles, text, hashtags and categories.'),
            'type' => $schema->string()->enum(Post::TYPES)->description('Only this kind of post.'),
            'status' => $schema->string()->enum(['published', 'draft', 'all'])->description('Owner only. Defaults to all for the owner; visitors always see published posts.'),
            'page' => $schema->integer()->min(1)->description('Page number, starting at 1.'),
            'per_page' => $schema->integer()->min(1)->max(50)->description('Posts per page (default 10).'),
        ];
    }
}
