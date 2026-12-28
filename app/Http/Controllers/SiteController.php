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

    public function post(string $slug): View
    {
        $post = Post::with(['category', 'hashtags', 'user', 'attachments'])->where('slug', $slug)->firstOrFail();
        abort_unless($post->isPublished() || auth()->user()?->is_owner, 404);

        $post->resolveFacebookLinkOnce();

        $comments = $post->comments()
            ->whereNull('parent_id')
            ->where('status', Comment::APPROVED)
            ->with(['visitor', 'approvedReplies.visitor', 'approvedReplies.approvedReplies.visitor'])
            ->orderBy('id')
            ->get();

        return view('site.post', compact('post', 'comments'));
    }

    public function page(string $slug): View
    {
        $page = Page::where('slug', $slug)->firstOrFail();
        abort_unless($page->is_published || auth()->user()?->is_owner, 404);

        return view('site.page', compact('page'));
    }

    public function feed(): Response
    {
        $posts = Post::published()->with('category')->latest('published_at')->limit(30)->get();

        return response()
            ->view('site.rss', ['posts' => $posts, 'settings' => Setting::all_values()])
            ->header('Content-Type', 'application/rss+xml; charset=UTF-8');
    }
}
