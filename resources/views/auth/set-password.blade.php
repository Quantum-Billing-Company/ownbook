@extends('layouts.app', ['title' => 'Choose a password'])

@section('body')
<div class="layout single">
    <main class="card" style="max-width:460px;margin:0 auto">
        <h1 style="margin-top:0">Welcome, {{ $user->name }}</h1>
        <p>Your email {{ $user->email }} is confirmed once you choose a password.</p>
        @if ($errors->any())<div class="alert err">{{ $errors->first() }}</div>@endif
        <form method="post" action="{{ $action }}">
            @csrf
            <label for="password">Password (at least 10 characters)</label>
            <input type="password" id="password" name="password" required minlength="10" autocomplete="new-password">
            <label for="password_confirmation">Password again</label>
            <input type="password" id="password_confirmation" name="password_confirmation" required minlength="10" autocomplete="new-password">
            <p><button class="btn" type="submit">Save and continue</button></p>
        </form>
    </main>
</div>
@endsection
