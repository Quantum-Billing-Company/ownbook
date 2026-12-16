@extends('layouts.app', ['title' => $post->title ?: \Illuminate\Support\Str::limit($post->excerpt(60), 60), 'metaDescription' => $post->excerpt(160)])

@section('body')
<div class="layout">
    <main>
        @if (session('status'))<div class="alert ok">{{ session('status') }}</div>@endif
        @if ($errors->any())<div class="alert err">{{ $errors->first() }}</div>@endif
        @include('site._post_card', ['post' => $post, 'full' => true])
        <div class="card" id="comments">
            <h3 style="margin-top:0">Comments</h3>
            @php($canComment = auth()->check() && $siteSettings['comments_enabled'] && $post->allow_comments)
            @forelse ($comments as $comment)
                @include('site._comment', ['comment' => $comment, 'canComment' => $canComment])
            @empty
                <p class="meta">No comments yet.</p>
            @endforelse
            @if ($siteSettings['comments_enabled'] && $post->allow_comments)
                @auth
                    <form method="post" action="{{ route('post.comment', $post) }}" style="margin-top:16px">
                        @csrf
                        <textarea name="body" rows="3" required maxlength="5000" placeholder="Write a comment…" dir="auto">{{ old('body') }}</textarea>
                        <p><button class="btn" type="submit">Comment</button></p>
                    </form>
                @else
                    <p class="meta" style="margin-top:16px">To comment, ask your AI assistant: “Comment on post {{ $post->id }} at {{ url('/mcp') }}”@if ($siteSettings['registration_enabled']), or <a href="{{ route('register') }}">join</a> and <a href="{{ route('login') }}">sign in</a> to comment here.@else.@endif</p>
                @endauth
            @else
                <p class="meta" style="margin-top:16px">Comments are closed.</p>
            @endif
        </div>
    </main>
    @include('site._sidebar')
</div>
@endsection
