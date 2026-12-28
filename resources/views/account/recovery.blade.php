@extends('layouts.app', ['title' => __('Recovery codes')])

@section('body')
<div class="layout single">
    <main class="card" style="max-width:520px;margin:0 auto">
        <h1 style="margin-top:0">{{ __('Save your recovery codes') }}</h1>
        <div class="alert ok">{{ __('Two-factor sign-in is on.') }}</div>
        <p>{{ __('If you lose your phone, each of these codes lets you sign in once. Keep them somewhere safe, such as a password manager. They are shown only now.') }}</p>
        <pre dir="ltr" style="background:var(--bg);padding:12px;border-radius:8px;font-size:1.05rem;columns:2">@foreach ($codes as $code){{ $code }}
@endforeach</pre>
        <p><a class="btn" href="{{ auth()->user()->is_owner ? route('dashboard') : route('home') }}">{{ __('I saved them, continue') }}</a></p>
    </main>
</div>
@endsection
