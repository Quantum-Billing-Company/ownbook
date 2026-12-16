@extends('layouts.app', ['title' => 'Confirmed'])

@section('body')
<div class="layout single">
    <main class="card">
        <div class="alert ok">Your email is confirmed{{ $visitor->username ? ' and the name “'.$visitor->display_name.'” (@'.$visitor->username.') is reserved for you' : '' }}.</div>
        @foreach ($notes as $note)<div class="alert err">{{ $note }}</div>@endforeach

        @if ($comment_status === 'approved')
            <p>Your comment is now published. <a href="{{ $comment->post->url() }}#comment-{{ $comment->id }}">See it</a></p>
        @elseif ($comment_status === 'pending')
            <p>Your comment will appear once the site owner approves it.</p>
        @endif

        <h3>Your visitor key</h3>
        <p>Give this key to your AI assistant for this site. With it, your comments and likes count as you and publish straight away. Keep it private; it is shown only once.</p>
        <code class="block" style="font-size:1rem">{{ $key }}</code>
        <p class="meta">You can say: “My visitor key for {{ parse_url(url('/'), PHP_URL_HOST) }} is {{ $key }}”.</p>
    </main>
</div>
@endsection
