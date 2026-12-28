@php($pageNo = $posts->currentPage())
@php($baseTitle = $heading ?? null)
@php($prevUrl = $pageNo === 2 ? request()->fullUrlWithoutQuery('page') : $posts->previousPageUrl())
@extends('layouts.app', [
    'title' => $pageNo > 1 ? trim(($baseTitle ? $baseTitle.' · ' : '').__('Page :number', ['number' => $pageNo])) : $baseTitle,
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
        @if (session('status'))<div class="alert ok">{{ __(session('status')) }}</div>@endif
        @if (auth()->user()?->is_owner && empty($heading) && $search === '' && $posts->onFirstPage())
            @include('site._composer')
            @php($draftCount = \App\Models\Post::unpublished()->count())
            @if ($draftCount)
                <div class="card drafts-note">📝 {{ trans_choice('You have :count draft or scheduled post.|You have :count drafts or scheduled posts.', $draftCount) }} <a href="{{ route('dashboard') }}#drafts">{{ __('See and publish them') }}</a></div>
            @endif
        @endif
        @if (!empty($heading))
            <div class="card"><h1 style="margin:0">{{ $heading }}</h1>@if (!empty($subheading))<p class="meta">{{ $subheading }}</p>@endif</div>
        @endif
        @if ($search !== '')
            <div class="card">{{ __('Results for “:search”', ['search' => $search]) }} · <a href="{{ url()->current() }}">{{ __('Clear') }}</a></div>
        @endif
        {{-- Each page is a block of its own, so the script can add the next page under it. --}}
        <div id="feed-posts">
            <div class="feed-page" data-page="{{ $pageNo }}" data-url="{{ $pageNo > 1 ? $posts->url($pageNo) : request()->fullUrlWithoutQuery('page') }}">
                @forelse ($posts as $post)
                    @include('site._post_card', ['post' => $post])
                @empty
                    <div class="card">{{ __('No posts yet.') }}</div>
                @endforelse
            </div>
        </div>
        {{-- Real links: they work without JavaScript and let search engines reach every page. --}}
        <nav class="pagination" id="feed-pager" aria-label="{{ __('Pages') }}" data-next="{{ $posts->nextPageUrl() }}">
            @if ($prevUrl)<a class="btn secondary" rel="prev" href="{{ $prevUrl }}">{{ __('Newer') }}</a>@endif
            @if ($posts->lastPage() > 1)<span class="meta">{{ __('Page :number of :total', ['number' => $pageNo, 'total' => $posts->lastPage()]) }}</span>@endif
            @if ($posts->nextPageUrl())<a class="btn secondary" rel="next" href="{{ $posts->nextPageUrl() }}">{{ __('Older') }}</a>@endif
        </nav>
    </main>
    @include('site._sidebar')
</div>
@endsection
