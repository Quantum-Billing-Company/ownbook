@extends('layouts.app', ['title' => $page->title])

@section('body')
<div class="layout">
    <main>
        <article class="card" dir="auto">
            <h1 style="margin-top:0">{{ $page->title }}</h1>
            <div class="post-body">{{ \App\Support\Markdown::render($page->body) }}</div>
            @if (auth()->user()?->is_owner)
                <form method="post" action="{{ route('page.delete', $page) }}" onsubmit="return confirm(@js(__('Delete this page? This cannot be undone.')))" style="margin-top:12px">
                    @csrf @method('DELETE')
                    <button type="submit" class="link-danger">{{ __('Delete page') }}</button>
                </form>
            @endif
        </article>
    </main>
    @include('site._sidebar')
</div>
@endsection
