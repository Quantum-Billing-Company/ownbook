@extends('layouts.app', ['title' => $heading ?? null])

@section('body')
<div class="layout">
    <main>
        @if (session('status'))<div class="alert ok">{{ session('status') }}</div>@endif
        @if (auth()->user()?->is_owner && empty($heading) && $search === '' && $posts->onFirstPage())
            @include('site._composer')
        @endif
        @if (!empty($heading))
            <div class="card"><h1 style="margin:0">{{ $heading }}</h1>@if (!empty($subheading))<p class="meta">{{ $subheading }}</p>@endif</div>
        @endif
        @if ($search !== '')
            <div class="card">Results for “{{ $search }}” · <a href="{{ url()->current() }}">Clear</a></div>
        @endif
        @forelse ($posts as $post)
            @include('site._post_card', ['post' => $post])
        @empty
            <div class="card">No posts yet.</div>
        @endforelse
        <div class="pagination">
            @if ($posts->previousPageUrl())<a class="btn secondary" href="{{ $posts->previousPageUrl() }}">Newer</a>@endif
            @if ($posts->nextPageUrl())<a class="btn secondary" href="{{ $posts->nextPageUrl() }}">Older</a>@endif
        </div>
    </main>
    @include('site._sidebar')
</div>
@endsection
