<?php

namespace App\Mcp\Tools\Shared;

use App\Mcp\Tools\BaseTool;
use App\Models\Category;
use App\Models\Hashtag;
use App\Models\Page;
use App\Models\Post;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('site_info')]
#[Description('Get this site\'s title, owner, topics (categories and popular hashtags), pages, and whether comments and likes are open. Call this first to see if the site matches the user\'s interests.')]
#[IsReadOnly]
class SiteInfo extends BaseTool
{
    public function handle(Request $request): Response
    {
        $settings = Setting::all_values();
        $owner = User::where('is_owner', true)->first();

        return $this->result([
            'title' => $settings['site_title'],
            'description' => $settings['site_description'],
            'owner' => $owner?->name,
            'url' => url('/'),
            'feed_url' => route('feed'),
            'fediverse_handle' => \App\Support\ActivityPub\Federation::enabled() ? \App\Support\ActivityPub\Federation::handle() : null,
            'posts' => Post::published()->count(),
            'last_post_at' => Post::published()->max('published_at'),
            'categories' => Category::withCount(['posts' => fn ($q) => $q->published()])
                ->orderByDesc('posts_count')->limit(30)->get()
                ->map(fn ($c) => ['name' => $c->name, 'slug' => $c->slug, 'posts' => $c->posts_count])->all(),
            'popular_hashtags' => Hashtag::withCount(['posts' => fn ($q) => $q->published()])
                ->orderByDesc('posts_count')->limit(20)->get()
                ->filter(fn ($h) => $h->posts_count > 0)
                ->map(fn ($h) => '#'.$h->name)->values()->all(),
            'pages' => Page::where('is_published', true)->orderBy('sort_order')->get(['title', 'slug'])->toArray(),
            'registration_enabled' => $settings['registration_enabled'],
            'register_url' => $settings['registration_enabled'] ? route('register') : null,
            'comments_enabled' => $settings['comments_enabled'],
            'likes_enabled' => $settings['likes_enabled'],
            'comment_rules' => $this->commentRules($settings),
        ]);
    }

    protected function commentRules(array $settings): string
    {
        if (! $settings['comments_enabled']) {
            return 'Comments are turned off.';
        }

        $rules = 'Comment with the user\'s chosen name. With an email address, the user gets a confirmation link; clicking it publishes the comment, reserves their name and gives them a visitor_key for later comments.';

        if ($settings['require_email_for_comments']) {
            $rules .= ' An email address (or a visitor_key) is required.';
        } elseif ($settings['moderate_unverified']) {
            $rules .= ' Comments without email are held for the owner to approve.';
        }

        return $rules;
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
