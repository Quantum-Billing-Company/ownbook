@php($pageNo = $posts->currentPage())
@php($baseTitle = $heading ?? null)
@php($prevUrl = $pageNo === 2 ? request()->fullUrlWithoutQuery('page') : $posts->previousPageUrl())
@extends('layouts.app', [
    'title' => $pageNo > 1 ? trim(($baseTitle ? $baseTitle.' · ' : '').'Page '.$pageNo) : $baseTitle,
    'canonical' => $pageNo > 1 ? $posts->url($pageNo) : url()->current(),
    'noindex' => $search !== '',
])

@push('head')
    @if ($prevUrl)<link rel="prev" href="{{ $prevUrl }}">@endif
    @if ($posts->nextPageUrl())<link rel="next" href="{{ $posts->nextPageUrl() }}">@endif
@endpush

@push('scripts')
    <script src="{{ asset('js/feed.js') }}?v={{ config('app.version') }}" defer></script>
@endpush

@section('body')
<div class="layout">
    <main>
        @if (session('status'))<div class="alert ok">{{ session('status') }}</div>@endif
        @if (auth()->user()?->is_owner && empty($heading) && $search === '' && $posts->onFirstPage())
            @include('site._composer')
            @php($draftCount = \App\Models\Post::unpublished()->count())
            @if ($draftCount)
                <div class="card drafts-note">📝 {{ $draftCount === 1 ? 'You have 1 draft or scheduled post.' : 'You have '.$draftCount.' drafts or scheduled posts.' }} <a href="{{ route('dashboard') }}#drafts">See and publish them</a></div>
            @endif
        @endif
        @if (!empty($heading))
            <div class="card"><h1 style="margin:0">{{ $heading }}</h1>@if (!empty($subheading))<p class="meta">{{ $subheading }}</p>@endif</div>
        @endif
        @if ($search !== '')
            <div class="card">Results for “{{ $search }}” · <a href="{{ url()->current() }}">Clear</a></div>
        @endif
        {{-- Each page is a block of its own, so the script can add the next page under it. --}}
        <div id="feed-posts">
            <div class="feed-page" data-page="{{ $pageNo }}" data-url="{{ $pageNo > 1 ? $posts->url($pageNo) : request()->fullUrlWithoutQuery('page') }}">
                @forelse ($posts as $post)
                    @include('site._post_card', ['post' => $post])
                @empty
                    <div class="card">No posts yet.</div>
                @endforelse
            </div>
        </div>
        {{-- Real links: they work without JavaScript and let search engines reach every page. --}}
        <nav class="pagination" id="feed-pager" aria-label="Pages" data-next="{{ $posts->nextPageUrl() }}">
            @if ($prevUrl)<a class="btn secondary" rel="prev" href="{{ $prevUrl }}">Newer</a>@endif
            @if ($posts->lastPage() > 1)<span class="meta">Page {{ $pageNo }} of {{ $posts->lastPage() }}</span>@endif
            @if ($posts->nextPageUrl())<a class="btn secondary" rel="next" href="{{ $posts->nextPageUrl() }}">Older</a>@endif
        </nav>
    </main>
    @include('site._sidebar')
</div>
@endsection
