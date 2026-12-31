@extends('layouts.app', ['title' => $page->title, 'metaDescription' => \Illuminate\Support\Str::limit($page->excerptText(), 160)])

@section('body')
<div class="layout">
    <main>
        @if (session('status'))<div class="alert ok">{{ __(session('status')) }}</div>@endif
        <article class="card" dir="auto">
            <h1 style="margin-top:0">{{ $page->title }}</h1>
            @unless ($page->is_published)<p><span class="badge draft">{{ __('Draft · only you can see it') }}</span></p>@endunless
            <div class="post-body article-body">{{ $page->bodyHtml() }}</div>
            @if (auth()->user()?->is_owner)
                <form method="post" action="{{ route('page.delete', $page) }}" onsubmit="return confirm(@js(__('Delete this page? This cannot be undone.')))" style="margin-top:12px;display:flex;gap:14px;align-items:center">
                    <a class="btn small" href="{{ route('pages.edit', $page) }}">{{ __('Edit page') }}</a>
                    <a href="{{ route('pages') }}">{{ __('Pages') }}</a>
                    @csrf @method('DELETE')
                    <button type="submit" class="link-danger">{{ __('Delete page') }}</button>
                </form>
            @endif
        </article>
    </main>
    @include('site._sidebar')
</div>
@endsection
