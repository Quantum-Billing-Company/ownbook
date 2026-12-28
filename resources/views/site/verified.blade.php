@extends('layouts.app', ['title' => __('Confirmed')])

@section('body')
<div class="layout single">
    <main class="card">
        <div class="alert ok">{{ $visitor->username ? __('Your email is confirmed and the name “:name” (@:username) is reserved for you.', ['name' => $visitor->display_name, 'username' => $visitor->username]) : __('Your email is confirmed.') }}</div>
        @foreach ($notes as $note)<div class="alert err">{{ $note }}</div>@endforeach

        @if ($comment_status === 'approved')
            <p>{{ __('Your comment is now published.') }} <a href="{{ $comment->post->url() }}#comment-{{ $comment->id }}">{{ __('See it') }}</a></p>
        @elseif ($comment_status === 'pending')
            <p>{{ __('Your comment will appear once the site owner approves it.') }}</p>
        @endif

        <h3>{{ __('Your visitor key') }}</h3>
        <p>{{ __('Give this key to your AI assistant for this site. With it, your comments and likes count as you and publish straight away. Keep it private; it is shown only once.') }}</p>
        <code class="block" style="font-size:1rem">{{ $key }}</code>
        <p class="meta">{{ __('You can say: “My visitor key for :site is :key”.', ['site' => parse_url(url('/'), PHP_URL_HOST), 'key' => $key]) }}</p>
    </main>
</div>
@endsection
