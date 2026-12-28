@extends('layouts.app', ['title' => __('Set up two-factor sign-in')])

@section('body')
<div class="layout single">
    <main class="card" style="max-width:520px;margin:0 auto">
        <h1 style="margin-top:0">{{ __('Set up two-factor sign-in') }}</h1>
        <p>{{ $isOwner ? __('Your owner account uses a code from an authenticator app as well as the password. This takes a minute, once.') : __('Every account on this site uses a code from an authenticator app as well as the password. This takes a minute, once.') }}</p>
        <ol>
            <li>{{ __('Open an authenticator app on your phone, such as Google Authenticator, Microsoft Authenticator, 1Password or Authy.') }}</li>
            <li>{{ __('Scan this code, or type the key below.') }}</li>
            <li>{{ __('Enter the 6-digit code the app shows.') }}</li>
        </ol>
        <div style="text-align:center;margin:12px 0">{!! $qr !!}</div>
        <p class="meta" style="text-align:center">{{ __('Key:') }} <code dir="ltr">{{ $secret }}</code></p>
        @if ($errors->any())<div class="alert err">{{ __($errors->first()) }}</div>@endif
        <form method="post" action="{{ route('two-factor.setup') }}">
            @csrf
            <label for="code">{{ __('6-digit code') }}</label>
            <input type="text" id="code" name="code" inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" autocomplete="one-time-code" required autofocus dir="ltr">
            <p><button class="btn" type="submit">{{ __('Turn on and sign in') }}</button></p>
        </form>
    </main>
</div>
@endsection
