@extends('layouts.app', ['title' => $post->title ?: \Illuminate\Support\Str::limit($post->excerpt(60), 60), 'metaDescription' => $post->excerpt(160)])

@if ($post->isPublished() && ($video = $post->videos()->first()))
@push('head')
    {{-- Lets search engines list the video and other sites show a player for a shared link. --}}
    <meta property="og:type" content="video.other">
    <meta property="og:title" content="{{ $post->title ?: $post->excerpt(80) }}">
    <meta property="og:url" content="{{ $post->url() }}">
    <meta property="og:video" content="{{ url($video->url()) }}">
    <meta property="og:video:type" content="{{ $video->mime }}">
    @if ($video->width)<meta property="og:video:width" content="{{ $video->width }}">
    <meta property="og:video:height" content="{{ $video->height }}">@endif
    @if ($video->poster_path)<meta property="og:image" content="{{ url($video->posterUrl()) }}">@endif
    @php($videoData = array_filter(['@'.'context' => 'https://schema.org', '@'.'type' => 'VideoObject', 'name' => $post->title ?: ($post->excerpt(80) ?: $video->original_name), 'description' => $post->excerpt(300), 'thumbnailUrl' => $video->poster_path ? url($video->posterUrl()) : null, 'uploadDate' => $post->published_at->toIso8601String(), 'duration' => $video->duration ? 'PT'.$video->duration.'S' : null, 'contentUrl' => url($video->url())]))
    <script type="application/ld+json">{!! json_encode($videoData, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) !!}</script>
@endpush
@endif

@section('body')
<div class="layout">
    <main>
        @if (session('status'))<div class="alert ok">{{ __(session('status')) }}</div>@endif
        @if ($errors->any())<div class="alert err">{{ __($errors->first()) }}</div>@endif
        @include('site._post_card', ['post' => $post, 'full' => true])
        <div class="card" id="comments">
            <h3 style="margin-top:0">{{ __('Comments') }}</h3>
            @php($canComment = auth()->check() && $siteSettings['comments_enabled'] && $post->allow_comments)
            @forelse ($comments as $comment)
                @include('site._comment', ['comment' => $comment, 'canComment' => $canComment])
            @empty
                <p class="meta">{{ __('No comments yet.') }}</p>
            @endforelse
            @if ($siteSettings['comments_enabled'] && $post->allow_comments)
                @auth
                    <form method="post" action="{{ route('post.comment', $post) }}" style="margin-top:16px">
                        @csrf
                        <textarea name="body" rows="3" required maxlength="5000" placeholder="{{ __('Write a comment…') }}" dir="auto">{{ old('body') }}</textarea>
                        <p><button class="btn" type="submit">{{ __('Comment') }}</button></p>
                    </form>
                @else
                    @php($needEmail = $siteSettings['require_email_for_comments'])
                    <form method="post" action="{{ route('post.guest-comment', $post) }}" style="margin-top:16px" class="guest-comment">
                        @csrf
                        <textarea name="body" rows="3" required maxlength="5000" placeholder="{{ __('Write a comment…') }}" dir="auto">{{ old('body') }}</textarea>
                        <div class="row2">
                            <div><label for="gc-name">{{ __('Your name') }} <span class="meta">{{ $needEmail ? '' : __('(optional)') }}</span></label>
                                <input type="text" id="gc-name" name="name" value="{{ old('name') }}" maxlength="60" autocomplete="name" dir="auto" placeholder="{{ $needEmail ? '' : __('Anonymous') }}"></div>
                            <div><label for="gc-email">{{ __('Email') }} <span class="meta">{{ $needEmail ? __('(we send a link to confirm it)') : __('(optional, not shown)') }}</span></label>
                                <input type="email" id="gc-email" name="email" value="{{ old('email') }}" maxlength="191" autocomplete="email" @required($needEmail)></div>
                        </div>
                        {{-- Spam trap: people never see or fill it. Its name matches nothing browsers autofill. --}}
                        <div style="position:absolute;left:-5000px;inset-inline-start:-5000px;width:1px;height:1px;overflow:hidden" aria-hidden="true"><input type="text" name="ob_trap_c4" value="" tabindex="-1" autocomplete="off" data-lpignore="true" data-1p-ignore data-bwignore></div>
                        <p><button class="btn" type="submit">{{ __('Comment') }}</button></p>
                        <p class="meta">@if ($needEmail){{ __('Your comment appears once you open the link we email you.') }}@elseif ($siteSettings['moderate_unverified'] || $siteSettings['moderate_all']){{ __("Comments without a confirmed email wait for the owner's approval.") }}@endif
                            @if ($siteSettings['registration_enabled']) {{ __('Have an account?') }} <a href="{{ route('login') }}">{{ __('Sign in') }}</a> · <a href="{{ route('register') }}">{{ __('Join') }}</a>@endif
                            {{ __('Your AI assistant can comment too: “Comment on post :id at :url”.', ['id' => $post->id, 'url' => url('/mcp')]) }}</p>
                    </form>
                @endauth
            @else
                <p class="meta" style="margin-top:16px">{{ __('Comments are closed.') }}</p>
            @endif
        </div>
    </main>
    @include('site._sidebar')
</div>
@endsection
