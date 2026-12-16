@extends('layouts.app', ['title' => 'Confirm your name'])

@section('body')
<div class="layout single">
    <main class="card">
        @if ($valid)
            <h1 style="margin-top:0">Confirm your name</h1>
            <p>Confirm that this is your email address{{ $verification->requested_username ? ' and reserve the name “'.$verification->requested_username.'”' : '' }} on {{ $siteSettings['site_title'] }}.</p>
            @if ($verification->comment)
                <p class="meta">Your comment: “{{ \Illuminate\Support\Str::limit($verification->comment->body, 200) }}”</p>
            @endif
            <form method="post" action="{{ route('verify.confirm', $token) }}">
                @csrf
                <button class="btn" type="submit">Confirm</button>
            </form>
        @else
            <h1 style="margin-top:0">This link can't be used</h1>
            <p>The link has expired or was already used. Ask your AI assistant to send a new one.</p>
        @endif
    </main>
</div>
@endsection
