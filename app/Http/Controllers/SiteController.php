<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Comment;
use App\Models\Hashtag;
use App\Models\Page;
use App\Models\Post;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class SiteController extends Controller
{
    protected function feedView(Request $request, $query, array $extra = []): View
    {
        $search = trim((string) $request->query('q', ''));

        if ($search !== '') {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';
            $query->where(fn ($q) => $q->where('title', 'like', $like)->orWhere('body', 'like', $like));
        }

        $posts = $query->published()
            ->with(['category', 'hashtags', 'user', 'attachments'])
            ->latest('published_at')->latest('id')
            ->paginate(10)->withQueryString();

        // A page number past the end is not a real page (keeps search engines' lists clean).
        abort_if($posts->currentPage() > 1 && $posts->isEmpty(), 404);

        return view('site.feed', $extra + [
            'posts' => $posts,
            'search' => $search,
        ]);
    }

    public function home(Request $request): View
    {
        return $this->feedView($request, Post::query());
    }

    public function category(Request $request, string $slug): View
    {
        $category = Category::where('slug', $slug)->firstOrFail();

        return $this->feedView($request, Post::where('category_id', $category->id), [
            'heading' => $category->name,
            'subheading' => $category->description,
        ]);
    }

    public function hashtag(Request $request, string $tag): View
    {
        $hashtag = Hashtag::where('name', Hashtag::normalize($tag))->firstOrFail();

        return $this->feedView($request, Post::whereHas('hashtags', fn ($q) => $q->whereKey($hashtag->id)), [
            'heading' => '#'.$hashtag->name,
        ]);
    }

    public function post(Request $request, string $slug): View
    {
        $post = Post::with(['category', 'hashtags', 'user', 'attachments'])->where('slug', $slug)->firstOrFail();
        abort_unless($post->isPublished() || auth()->user()?->is_owner, 404);

        $post->resolveFacebookLinkOnce();
        \App\Support\PostStats::recordView($post, $request);

        $comments = $post->comments()
            ->whereNull('parent_id')
            ->where('status', Comment::APPROVED)
            ->with(['visitor', 'approvedReplies.visitor', 'approvedReplies.approvedReplies.visitor'])
            ->orderBy('id')
            ->get();

        return view('site.post', compact('post', 'comments'));
    }

    /** The language menu: remember the visitor's choice for a year and go back. */
    public function switchLocale(Request $request, string $code): \Illuminate\Http\RedirectResponse
    {
        abort_unless(\App\Support\Locales::valid($code), 404);

        $back = url()->previous();
        $sameSite = parse_url($back, PHP_URL_HOST) === $request->getHost();

        return redirect($sameSite ? $back : route('home'))
            ->withCookie(cookie(\App\Support\Locales::COOKIE, $code, 60 * 24 * 365));
    }

    /** sitemap.xml: the home page, every published post and page, topics and hashtags. */
    public function sitemap(): Response
    {
        $urls = [['loc' => route('home'), 'lastmod' => Post::published()->max('updated_at')],
            ['loc' => route('reader-app'), 'lastmod' => null], ['loc' => route('get-ownbook'), 'lastmod' => null]];
        Post::published()->select(['id', 'slug', 'updated_at'])->latest('published_at')->limit(45000)->get()
            ->each(function (Post $p) use (&$urls) { $urls[] = ['loc' => $p->url(), 'lastmod' => $p->updated_at]; });
        Page::where('is_published', true)->get(['slug', 'updated_at'])
            ->each(function (Page $p) use (&$urls) { $urls[] = ['loc' => $p->url(), 'lastmod' => $p->updated_at]; });
        Category::whereHas('posts', fn ($q) => $q->published())->get()
            ->each(function (Category $c) use (&$urls) { $urls[] = ['loc' => $c->url(), 'lastmod' => null]; });
        Hashtag::whereHas('posts', fn ($q) => $q->published())->limit(2000)->get()
            ->each(function (Hashtag $h) use (&$urls) { $urls[] = ['loc' => $h->url(), 'lastmod' => null]; });

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($urls as $u) {
            $lastmod = $u['lastmod'] ? '<lastmod>'.\Illuminate\Support\Carbon::parse($u['lastmod'])->toAtomString().'</lastmod>' : '';
            $xml .= '  <url><loc>'.e($u['loc']).'</loc>'.$lastmod.'</url>'."\n";
        }
        $xml .= '</urlset>'."\n";

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /** "Read this site in the app": QR code, Google Play badge and the link that opens the app. */
    public function readerApp(): View
    {
        return view('site.reader-app');
    }

    /** "Want a site like this? It's free.": a short guide to getting Ownbook. */
    public function getOwnbook(): View
    {
        return view('site.get-ownbook');
    }

    /** robots.txt that points search engines at the sitemap and keeps them out of private pages. */
    public function robots(): Response
    {
        $text = "User-agent: *\n"
            ."Disallow: /dashboard\n"
            ."Disallow: /account\n"
            ."Disallow: /install/\n"
            ."Disallow: /two-factor\n"
            ."Disallow: /lang/\n"
            ."Disallow: /*?q=\n"
            ."\nSitemap: ".route('sitemap')."\n";

        return response($text, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function page(string $slug): View
    {
        $page = Page::where('slug', $slug)->firstOrFail();
        abort_unless($page->is_published || auth()->user()?->is_owner, 404);

        return view('site.page', compact('page'));
    }

    public function feed(): Response
    {
        $posts = Post::published()->with(['category', 'hashtags', 'attachments', 'user'])->latest('published_at')->limit(30)->get();

        return response()
            ->view('site.rss', ['posts' => $posts, 'settings' => Setting::all_values()])
            ->header('Content-Type', 'application/rss+xml; charset=UTF-8');
    }
}
