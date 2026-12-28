@extends('layouts.app', ['title' => __('Confirm your name')])

@section('body')
<div class="layout single">
    <main class="card">
        @if ($valid)
            <h1 style="margin-top:0">{{ __('Confirm your name') }}</h1>
            <p>{{ $verification->requested_username ? __('Confirm that this is your email address and reserve the name “:name” on :site.', ['name' => $verification->requested_username, 'site' => $siteSettings['site_title']]) : __('Confirm that this is your email address on :site.', ['site' => $siteSettings['site_title']]) }}</p>
            @if ($verification->comment)
                <p class="meta">{{ __('Your comment:') }} “{{ \Illuminate\Support\Str::limit($verification->comment->body, 200) }}”</p>
            @endif
            <form method="post" action="{{ route('verify.confirm', $token) }}">
                @csrf
                <button class="btn" type="submit">{{ __('Confirm') }}</button>
            </form>
        @else
            <h1 style="margin-top:0">{{ __("This link can't be used") }}</h1>
            <p>{{ __('The link has expired or was already used. Ask your AI assistant to send a new one.') }}</p>
        @endif
    </main>
</div>
@endsection
