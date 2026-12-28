@extends('layouts.app', ['title' => __('Choose a password')])

@section('body')
<div class="layout single">
    <main class="card" style="max-width:460px;margin:0 auto">
        <h1 style="margin-top:0">{{ __('Welcome, :name', ['name' => $user->name]) }}</h1>
        <p>{{ __('Your email :email is confirmed once you choose a password.', ['email' => $user->email]) }}</p>
        @if ($errors->any())<div class="alert err">{{ __($errors->first()) }}</div>@endif
        <form method="post" action="{{ $action }}">
            @csrf
            <label for="password">{{ __('Password (at least 10 characters)') }}</label>
            <input type="password" id="password" name="password" required minlength="10" autocomplete="new-password">
            <label for="password_confirmation">{{ __('Password again') }}</label>
            <input type="password" id="password_confirmation" name="password_confirmation" required minlength="10" autocomplete="new-password">
            <p><button class="btn" type="submit">{{ __('Save and continue') }}</button></p>
        </form>
    </main>
</div>
@endsection
