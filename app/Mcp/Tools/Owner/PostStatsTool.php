<?php

namespace App\Mcp\Tools\Owner;

use App\Mcp\Tools\BaseTool;
use App\Support\PostStats;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('post_stats')]
#[Description('Simple stats counted on this site: views (people who opened a post, once a day each; search engines, link previews and the owner are not counted), reactions and comments per post, site totals for the period and views per day. Sort by views, reactions, comments or recent. Good for "what did people like this week?".')]
#[IsReadOnly]
class PostStatsTool extends BaseTool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'days' => 'nullable|integer|in:'.implode(',', PostStats::PERIODS),
            'sort' => 'nullable|string|in:'.implode(',', PostStats::SORTS),
            'limit' => 'nullable|integer|min:1|max:100',
            'daily' => 'nullable|boolean',
        ]);

        $days = PostStats::normalizePeriod($data['days'] ?? 30);
        $sort = $data['sort'] ?? 'views';

        $result = [
            'period' => $days > 0 ? "last $days days" : 'all time',
            'totals' => PostStats::totals($days),
            'all_time' => $days > 0 ? PostStats::totals(0) : null,
            'posts' => PostStats::posts($days, $sort, $data['limit'] ?? 20)->map(fn (array $row) => array_filter([
                'id' => $row['post']->id,
                'title' => $row['post']->title ?: $row['post']->excerpt(80),
                'published_at' => $row['post']->published_at?->toIso8601String(),
                'views_in_period' => $days > 0 ? $row['views_period'] : null,
                'views_all_time' => $row['views'],
                'reactions' => $row['reactions'],
                'reaction_counts' => $row['reaction_counts'] ?: null,
                'comments' => $row['comments'],
                'url' => $row['post']->url(),
            ], fn ($v) => $v !== null))->values()->all(),
        ];

        if ($data['daily'] ?? false) {
            $result['views_per_day'] = PostStats::daily($days);
        }

        return $this->result(array_filter($result, fn ($v) => $v !== null));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'days' => $schema->integer()->enum(PostStats::PERIODS)->description('Period in days: 7, 30 (default), 365, or 0 for all time.'),
            'sort' => $schema->string()->enum(PostStats::SORTS)->description('views (default, in the period), reactions, comments or recent. Reactions and comments are all-time totals.'),
            'limit' => $schema->integer()->min(1)->max(100)->description('How many posts (default 20).'),
            'daily' => $schema->boolean()->description('Also return the site\'s views per day for the period (up to a year).'),
        ];
    }
}
