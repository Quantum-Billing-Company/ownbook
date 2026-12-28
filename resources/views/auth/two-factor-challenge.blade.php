@extends('layouts.app', ['title' => __('Enter your code')])

@section('body')
<div class="layout single">
    <main class="card" style="max-width:420px;margin:0 auto">
        <h1 style="margin-top:0">{{ __('Enter your code') }}</h1>
        @if ($errors->any())<div class="alert err">{{ __($errors->first()) }}</div>@endif
        <form method="post" action="{{ route('two-factor.challenge') }}">
            @csrf
            <label for="code">{{ __('6-digit code from your authenticator app') }}</label>
            <input type="text" id="code" name="code" inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" autocomplete="one-time-code" autofocus dir="ltr">
            <p><button class="btn" type="submit">{{ __('Sign in') }}</button></p>
        </form>
        <details>
            <summary class="meta" style="cursor:pointer">{{ __('Lost your phone? Use a recovery code') }}</summary>
            <form method="post" action="{{ route('two-factor.challenge') }}">
                @csrf
                <label for="recovery_code">{{ __('Recovery code') }}</label>
                <input type="text" id="recovery_code" name="recovery_code" autocomplete="off" dir="ltr">
                <p><button class="btn secondary" type="submit">{{ __('Sign in with recovery code') }}</button></p>
            </form>
        </details>
    </main>
</div>
@endsection
