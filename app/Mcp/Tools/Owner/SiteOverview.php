<?php

namespace App\Mcp\Tools\Owner;

use App\Mcp\Tools\BaseTool;
use App\Models\Comment;
use App\Models\Page;
use App\Models\Post;
use App\Models\Setting;
use App\Models\Visitor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('site_overview')]
#[Description('Owner dashboard: counts of posts, drafts, uncategorized posts, comments waiting for approval, recent comments, views in the last 7 and 30 days (post_stats has them per post) and current settings. A good first call for a scheduled check.')]
#[IsReadOnly]
class SiteOverview extends BaseTool
{
    public function handle(Request $request): Response
    {
        return $this->result([
            'owner' => $request->user()->name,
            'site_url' => url('/'),
            'posts_published' => Post::published()->count(),
            'posts_draft' => Post::where('status', 'draft')->count(),
            'posts_uncategorized' => Post::uncategorized()->count(),
            'pages' => Page::count(),
            'comments_waiting_approval' => Comment::where('status', Comment::PENDING)->count(),
            'comments_waiting_email_confirmation' => Comment::where('status', Comment::UNVERIFIED)->count(),
            'comments_last_24h' => Comment::where('created_at', '>=', now()->subDay())->count(),
            'views_last_7_days' => \App\Support\PostStats::totals(7)['views'],
            'views_last_30_days' => \App\Support\PostStats::totals(30)['views'],
            'views_all_time' => (int) Post::sum('views_count'),
            'verified_visitors' => Visitor::whereNotNull('verified_at')->count(),
            'recent_comments' => Comment::with(['visitor', 'post'])->latest('id')->limit(10)->get()
                ->map(fn (Comment $c) => $c->toSummary(true) + ['post_title' => $c->post?->title ?? $c->post?->excerpt(60)])->all(),
            'settings' => Setting::publicValues(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
