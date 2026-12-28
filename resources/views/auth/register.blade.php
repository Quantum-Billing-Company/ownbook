@extends('layouts.app', ['title' => __('Join')])

@section('body')
<div class="layout single">
    <main class="card" style="max-width:460px;margin:0 auto">
        <h1 style="margin-top:0">{{ __('Join :site', ['site' => $siteSettings['site_title']]) }}</h1>
        @if (session('status'))
            <div class="alert ok">{{ __(session('status')) }}</div>
            <p>{{ __('Open the link in the email to choose your password and set up two-factor sign-in.') }}</p>
        @else
            @if ($errors->any())<div class="alert err">{{ __($errors->first()) }}</div>@endif
            <p class="meta">{{ __('Members can comment and like here on the website. Your name is reserved for you once you confirm your email.') }}</p>
            <form method="post" action="{{ route('register') }}">
                @csrf
                <label for="name">{{ __('Your name') }}</label>
                <input type="text" id="name" name="name" value="{{ old('name') }}" required minlength="2" maxlength="60" autocomplete="name" dir="auto">
                <label for="email">{{ __('Email') }}</label>
                <input type="email" id="email" name="email" value="{{ old('email') }}" required autocomplete="email">
                {{-- Spam trap: people never see or fill it. Its name matches nothing browsers autofill. --}}
                <div style="position:absolute;left:-5000px;inset-inline-start:-5000px;width:1px;height:1px;overflow:hidden" aria-hidden="true"><input type="text" name="ob_trap_x7" value="" tabindex="-1" autocomplete="off" data-lpignore="true" data-1p-ignore data-bwignore></div>
                <p><button class="btn" type="submit">{{ __('Send me the link') }}</button></p>
            </form>
            <p class="meta">{{ __('Already a member?') }} <a href="{{ route('login') }}">{{ __('Sign in') }}</a></p>
        @endif
    </main>
</div>
@endsection
