<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Support\RichText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The owner's pages (About us, Privacy policy...): write them, order them, choose where they are linked. */
class PageController extends Controller
{
    public function index(): View
    {
        $slugs = Page::pluck('slug')->all();

        return view('pages.index', [
            'pages' => Page::ordered()->get(),
            'starters' => array_diff_key(Page::STARTERS, array_flip($slugs)),
        ]);
    }

    public function create(Request $request): View
    {
        $slug = (string) $request->query('start');
        $starter = Page::STARTERS[$slug] ?? null;

        return view('pages.edit', ['page' => new Page([
            'title' => $starter ? __($starter[0]) : '',
            'slug' => $starter ? $slug : '',
            'body_format' => 'html',
            'is_published' => true,
            'show_in_menu' => ! $starter || in_array('header', $starter[1], true),
            'show_in_sidebar' => false,
            'show_in_footer' => $starter && in_array('footer', $starter[1], true),
        ])]);
    }

    public function edit(Page $page): View
    {
        return view('pages.edit', ['page' => $page]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, new Page);
    }

    public function update(Request $request, Page $page): RedirectResponse
    {
        return $this->save($request, $page);
    }

    public function move(Request $request, Page $page): RedirectResponse
    {
        $page->move($request->validate(['action' => 'required|in:up,down'])['action'] === 'up' ? -1 : 1);

        return redirect()->route('pages')->with('status', __('Page order saved.'));
    }

    protected function save(Request $request, Page $page): RedirectResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:190',
            'slug' => 'nullable|string|max:100',
            'html' => 'nullable|string|max:'.RichText::MAX_LENGTH,
        ]);

        $page->title = $data['title'];
        $page->setBody((string) ($data['html'] ?? ''), 'html');
        $page->is_published = ! $request->boolean('draft');
        foreach (['show_in_menu', 'show_in_sidebar', 'show_in_footer'] as $place) {
            $page->{$place} = $request->boolean($place);
        }
        $slug = trim((string) ($data['slug'] ?? ''), " /\t");
        if (! $page->exists || ($slug !== '' && $slug !== $page->slug)) {
            $page->slug = Page::uniqueSlug($slug ?: $page->title, $page->id);
        }
        $page->save();

        return redirect($page->url())->with('status', __('Page saved.'));
    }
}
