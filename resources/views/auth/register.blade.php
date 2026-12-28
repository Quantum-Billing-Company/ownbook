@extends('layouts.app', ['title' => 'Join'])

@section('body')
<div class="layout single">
    <main class="card" style="max-width:460px;margin:0 auto">
        <h1 style="margin-top:0">Join {{ $siteSettings['site_title'] }}</h1>
        @if (session('status'))
            <div class="alert ok">{{ session('status') }}</div>
            <p>Open the link in the email to choose your password and set up two-factor sign-in.</p>
        @else
            @if ($errors->any())<div class="alert err">{{ $errors->first() }}</div>@endif
            <p class="meta">Members can comment and like here on the website. Your name is reserved for you once you confirm your email.</p>
            <form method="post" action="{{ route('register') }}">
                @csrf
                <label for="name">Your name</label>
                <input type="text" id="name" name="name" value="{{ old('name') }}" required minlength="2" maxlength="60" autocomplete="name" dir="auto">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" value="{{ old('email') }}" required autocomplete="email">
                {{-- Spam trap: people never see or fill it. Its name matches nothing browsers autofill. --}}
                <div style="position:absolute;left:-5000px;width:1px;height:1px;overflow:hidden" aria-hidden="true"><input type="text" name="ob_trap_x7" value="" tabindex="-1" autocomplete="off" data-lpignore="true" data-1p-ignore data-bwignore></div>
                <p><button class="btn" type="submit">Send me the link</button></p>
            </form>
            <p class="meta">Already a member? <a href="{{ route('login') }}">Sign in</a>.</p>
        @endif
    </main>
</div>
@endsection
