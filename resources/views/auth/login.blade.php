@extends('layouts.app', ['title' => 'Sign in'])

@section('body')
<div class="layout single">
    <main class="card" style="max-width:420px;margin:0 auto">
        <h1 style="margin-top:0">Sign in</h1>
        @if (session('status'))<div class="alert ok">{{ session('status') }}</div>@endif
        @if ($errors->any())<div class="alert err">{{ $errors->first() }}</div>@endif
        <form method="post" action="{{ url('/login') }}">
            @csrf
            <label for="email">Email</label>
            <input type="email" id="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
            <label for="password">Password</label>
            <input type="password" id="password" name="password" required autocomplete="current-password">
            <label class="check"><input type="checkbox" name="remember" value="1" checked> Keep me signed in</label>
            <p><button class="btn" type="submit">Continue</button></p>
        </form>
        <p class="meta">Next you enter a code from your authenticator app. The first time, you set one up.</p>
        @if ($siteSettings['registration_enabled'])<p class="meta">New here? <a href="{{ route('register') }}">Join this site</a>.</p>@endif
    </main>
</div>
@endsection
