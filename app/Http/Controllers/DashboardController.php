<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\Comment;
use App\Models\Page;
use App\Models\Post;
use App\Models\Setting;
use App\Models\User;
use App\Support\PostWriter;
use Illuminate\Support\Str;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Laravel\Passport\Token;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $apps = Token::with('client')
            ->where('user_id', $user->id)
            ->where('revoked', false)
            ->where('expires_at', '>', now())
            ->get()
            ->groupBy('client_id')
            ->map(fn ($tokens) => [
                'client' => $tokens->first()->client,
                'last' => $tokens->max('created_at'),
            ])
            ->filter(fn ($a) => $a['client'] !== null)
            ->values();

        $statsDays = \App\Support\PostStats::normalizePeriod($request->query('stats_days', 30));
        $statsSort = in_array($request->query('stats_sort'), \App\Support\PostStats::SORTS, true) ? $request->query('stats_sort') : 'views';
        $statsLimit = $request->boolean('stats_all') ? 100 : 10;

        return view('dashboard', [
            'postStats' => [
                'days' => $statsDays,
                'sort' => $statsSort,
                'limit' => $statsLimit,
                'totals' => \App\Support\PostStats::totals($statsDays),
                'daily' => \App\Support\PostStats::daily($statsDays),
                'rows' => \App\Support\PostStats::posts($statsDays, $statsSort, $statsLimit),
                'published' => Post::published()->count(),
            ],
            'settings' => Setting::publicValues(),
            'hasImportToken' => Setting::get('import_token_hash') !== '',
            'importTokenHint' => Setting::get('import_token_hint'),
            'members' => User::where('is_owner', false)->with('visitor')->latest('id')->limit(100)->get(),
            'categories' => \App\Models\Category::orderBy('name')->pluck('name'),
            'uploadLimit' => $this->uploadLimit(),
            'pending' => Comment::with(['post', 'visitor'])->where('status', Comment::PENDING)->latest('id')->limit(50)->get(),
            'stats' => [
                'Published posts' => Post::published()->count(),
                'Drafts' => Post::where('status', 'draft')->count(),
                'Uncategorized' => Post::uncategorized()->count(),
                'Comments waiting' => Comment::where('status', Comment::PENDING)->count(),
                'Views, last 30 days' => \App\Support\PostStats::totals(30)['views'],
            ],
            'apps' => $apps,
            'apiKeys' => \App\Models\ApiKey::where('user_id', $request->user()->id)->latest('id')->get(),
            'pinned' => Post::pinned()->get(),
            'drafts' => Post::unpublished()->latest('updated_at')->limit(100)->get(),
            'social' => Setting::socialLinks(),
            'aboutPage' => Page::where('slug', Page::ABOUT_SLUG)->first(),
            'pageCount' => Page::count(),
            'directory' => $this->directory(),
        ]);
    }

    /** The Ownbook Reader list box: requests on the hub, this site's own state elsewhere. */
    protected function directory(): array
    {
        $hub = \App\Support\Directory::isHub();
        $askedAt = (int) Setting::get('directory_asked_at');

        return [
            'hub' => $hub,
            'hubUrl' => \App\Support\Directory::hubUrl(),
            'requests' => $hub ? \App\Models\DirectoryRequest::latest('updated_at')->limit(100)->get() : collect(),
            'listed' => $hub ? null : \App\Support\Directory::isListed(),
            'askedAt' => $askedAt > 0 ? \Illuminate\Support\Carbon::createFromTimestamp($askedAt) : null,
        ];
    }

    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'site_title' => 'required|string|max:120',
            'site_description' => 'nullable|string|max:500',
            'site_locale' => 'nullable|string|in:'.implode(',', array_keys(\App\Support\Locales::ALL)),
            'text_direction' => 'nullable|in:auto,rtl,ltr',
            'site_font' => 'nullable|in:'.implode(',', array_keys(\App\Support\Fonts::ALL)),
            'font_size' => 'nullable|integer|in:'.implode(',', \App\Support\Fonts::SIZES),
            'line_height' => 'nullable|in:'.implode(',', \App\Support\Fonts::LINE_HEIGHTS),
        ]);

        Setting::put('site_title', $data['site_title']);
        if (! empty($data['site_locale'])) {
            Setting::put('site_locale', $data['site_locale']);
        }
        if (! empty($data['text_direction'])) {
            Setting::put('text_direction', $data['text_direction']);
        }
        if (! empty($data['site_font'])) {
            Setting::put('site_font', $data['site_font']);
        }
        if (! empty($data['font_size'])) {
            Setting::put('font_size', (string) $data['font_size']);
        }
        if (! empty($data['line_height'])) {
            Setting::put('line_height', (string) $data['line_height']);
        }
        Setting::put('site_description', $data['site_description'] ?? '');

        foreach (Setting::EDITABLE_FLAGS as $flag) {
            Setting::put($flag, $request->boolean($flag));
        }
        // Shown as "Allow anonymous comments", the opposite of the stored setting.
        Setting::put('require_email_for_comments', ! $request->boolean('allow_anonymous_comments'));

        // Show the owner the site's language right away, not one they picked earlier in the menu.
        return back()->with('status', __('Settings saved.'))->withoutCookie(\App\Support\Locales::COOKIE);
    }

    public function moderate(Request $request, Comment $comment): RedirectResponse
    {
        $action = $request->validate(['action' => 'required|in:approve,reject,spam,delete'])['action'];

        if ($action === 'delete') {
            $comment->deleteWithReplies();

            return back()->with('status', __('Comment deleted.'));
        }

        $comment->update(['status' => match ($action) {
            'approve' => Comment::APPROVED,
            'reject' => Comment::REJECTED,
            'spam' => Comment::SPAM,
        }]);

        return back()->with('status', __('Comment updated.'));
    }

    public function deletePost(Post $post): RedirectResponse
    {
        $post->deleteWithEverything();

        return redirect()->route('home')->with('status', __('Post deleted.'));
    }

    public function siteIcon(Request $request): RedirectResponse
    {
        if ($request->boolean('remove')) {
            Setting::putSiteIcon(null);

            return back()->with('status', __('The site icon is back to the default.'));
        }

        $request->validate(['icon' => 'required|file|max:10240'], ['icon.max' => 'The icon can be up to 10 MB.']);
        try {
            Setting::putSiteIcon((string) file_get_contents($request->file('icon')->getRealPath()));
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['icon' => $e->getMessage()]);
        }

        return back()->with('status', __('Site icon saved.'));
    }

    /** Move one sidebar section up or down, or go back to the default order. */
    public function sidebar(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'action' => 'required|in:up,down,reset',
            'section' => 'required_unless:action,reset|in:'.implode(',', array_keys(Setting::SIDEBAR)),
        ]);

        $order = $data['action'] === 'reset' ? [] : Setting::sidebarOrder();
        if ($order) {
            $from = array_search($data['section'], $order, true);
            $to = $from + ($data['action'] === 'up' ? -1 : 1);
            if (isset($order[$to])) {
                [$order[$from], $order[$to]] = [$order[$to], $order[$from]];
            }
        }
        Setting::putSidebarOrder($order);

        return redirect(route('dashboard').'#sidebar-order')->with('status', __('Sidebar order saved.'));
    }

    public function profile(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'about' => 'nullable|string|max:20000',
            'social' => 'nullable|array',
            'social.*' => 'nullable|string|max:300',
        ]);

        try {
            Setting::putSocialLinks($data['social'] ?? []);
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['social' => $e->getMessage()]);
        }
        // Not in the form when the About page is HTML: that one is edited in the page editor.
        if ($request->has('about')) {
            Page::saveAbout($data['about'] ?? '');
        }

        return back()->with('status', __('Profile saved.'));
    }

    public function publish(Request $request, Post $post, PostWriter $writer): RedirectResponse
    {
        $action = $request->validate(['action' => 'required|in:publish,draft'])['action'];

        if ($action === 'publish') {
            // Publish now, also when it was set to publish later.
            $writer->update($post, ['status' => 'published'] + ($post->isScheduled() || ! $post->published_at ? ['publish_at' => now()->toDateTimeString()] : []));

            return redirect($post->fresh()->url())->with('status', __('Published.'));
        }

        $writer->update($post, ['status' => 'draft']);

        return back()->with('status', __('Moved to drafts. Only you can see it now.'));
    }

    public function pin(Request $request, Post $post): RedirectResponse
    {
        $action = $request->validate(['action' => 'required|in:pin,unpin,up,down'])['action'];

        match ($action) {
            'pin' => $post->pinAt(null),
            'unpin' => $post->unpin(),
            'up' => $post->pinAt(max(1, (int) $post->pinned_order - 1)),
            'down' => $post->pinAt((int) $post->pinned_order + 1),
        };

        return back()->with('status', match ($action) {
            'pin' => __('Pinned to the sidebar.'),
            'unpin' => __('Unpinned.'),
            default => __('Pinned posts reordered.'),
        });
    }

    public function deleteAttachment(Attachment $attachment, PostWriter $writer): RedirectResponse
    {
        $post = $attachment->post;
        $writer->update($post, [], [$attachment->id]);

        return redirect($post->url())->with('status', __('Removed from the post.'));
    }

    public function deletePage(Page $page): RedirectResponse
    {
        $page->delete();

        return redirect()->route('pages')->with('status', __('Page deleted.'));
    }

    public function revokeApp(Request $request, string $client): RedirectResponse
    {
        Token::where('user_id', $request->user()->id)->where('client_id', $client)->get()->each(function (Token $token) {
            $token->refreshToken?->revoke();
            $token->revoke();
        });

        return back()->with('status', __('Access removed. That app must sign in again to manage your site.'));
    }

    public function member(Request $request, User $user): RedirectResponse
    {
        abort_if($user->is_owner, 403);
        $action = $request->validate(['action' => 'required|in:block,unblock,reset_two_factor,delete'])['action'];

        $message = \App\Support\Members::moderate($user, $action);

        return back()->with('status', $message);
    }

    /** Make an owner API key for /mcp/owner. The key is shown once. */
    public function createApiKey(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'expires' => 'nullable|in:0,30,90,365',
        ]);
        if (\App\Models\ApiKey::where('user_id', $request->user()->id)->count() >= 50) {
            return back()->withErrors(['name' => __('You have 50 API keys. Revoke some before making more.')]);
        }

        [, $plain] = \App\Models\ApiKey::issue($request->user(), $data['name'], (int) ($data['expires'] ?? 0) ?: null);

        return redirect(route('dashboard').'#api-keys')->with('api_key', $plain)->with('status', __('API key made. Copy it now; it is shown only once.'));
    }

    public function revokeApiKey(Request $request, \App\Models\ApiKey $apiKey): RedirectResponse
    {
        abort_unless($apiKey->user_id === $request->user()->id, 404);
        $apiKey->delete();

        return redirect(route('dashboard').'#api-keys')->with('status', __('API key revoked. Apps using it can no longer connect.'));
    }

    public function importToken(Request $request): RedirectResponse
    {
        $token = 'imp_'.Str::random(48);
        Setting::put('import_token_hash', hash('sha256', $token));
        Setting::put('import_token_hint', substr($token, 0, 8).'…'.substr($token, -4));

        return back()->with('import_token', $token)->with('status', __('New import token made. Paste it into the browser extension now; it is shown only once.'));
    }

    public function revokeImportToken(Request $request): RedirectResponse
    {
        Setting::put('import_token_hash', '');
        Setting::put('import_token_hint', '');

        return back()->with('status', __('Import token removed. The extension can no longer send posts.'));
    }

    /**
     * The largest upload this server's PHP settings allow, in bytes.
     */
    protected function uploadLimit(): int
    {
        $toBytes = function (string $v): int {
            $v = trim($v);
            $n = (int) $v;

            return match (strtolower(substr($v, -1))) {
                'g' => $n * 1024 ** 3,
                'm' => $n * 1024 ** 2,
                'k' => $n * 1024,
                default => $n,
            };
        };

        $limits = array_filter([$toBytes((string) ini_get('upload_max_filesize')), $toBytes((string) ini_get('post_max_size'))]);

        return $limits ? min($limits) : 0;
    }

    /** Who reacted to a post, and with what. */
    public function reactions(Request $request, Post $post): \Illuminate\View\View
    {
        $filter = $request->query('r');
        $filter = \App\Support\Reactions::valid($filter) ? $filter : null;
        $owner = User::owner();

        $rows = $post->likes()->with('visitor')->latest('updated_at')
            ->when($filter, fn ($q) => $q->where('reaction', $filter))
            ->paginate(100)->withQueryString();

        return view('site.reactions', [
            'post' => $post,
            'rows' => $rows,
            'filter' => $filter,
            'counts' => $post->reactionCounts(),
            'ownerName' => $owner?->name,
        ]);
    }
}
