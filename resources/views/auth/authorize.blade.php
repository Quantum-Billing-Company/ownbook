@extends('layouts.app', ['title' => __('Allow access')])

@section('body')
<div class="layout single">
    <main class="card" style="max-width:480px;margin:0 auto">
        @if (! $user->is_owner)
        <h1 style="margin-top:0">{{ __('Owner access only') }}</h1>
        <p>{{ __("The app :app asked for owner access to :site, but you are signed in as a member. Only the site owner can connect an assistant here. Visitors' assistants use :url without signing in.", ['app' => $client->name, 'site' => $siteSettings['site_title'], 'url' => url('/mcp')]) }}</p>
        <form method="post" action="{{ route('passport.authorizations.deny') }}">
            @csrf
            @method('DELETE')
            <input type="hidden" name="state" value="{{ $request->state }}">
            <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
            <input type="hidden" name="auth_token" value="{{ $authToken }}">
            <button class="btn secondary" type="submit">{{ __('Go back') }}</button>
        </form>
        @else
        <h1 style="margin-top:0">{{ __('Allow :app to manage your site?', ['app' => $client->name]) }}</h1>
        <p>{{ __(':app is asking for owner access to :site. It will be able to publish, edit and delete posts and pages, reply to comments, moderate comments and change settings for you.', ['app' => $client->name, 'site' => $siteSettings['site_title']]) }}</p>
        @php($redirect = request()->query('redirect_uri', $client->redirect_uris[0] ?? null))
        @if ($redirect)<p class="meta">{{ __('After you choose, you go back to: :url', ['url' => $redirect]) }}</p>@endif
        <p class="meta">{{ __('Signed in as :name (:email). You can remove this access later from the dashboard.', ['name' => $user->name, 'email' => $user->email]) }}</p>
        <div style="display:flex;gap:10px">
            <form method="post" action="{{ route('passport.authorizations.approve') }}">
                @csrf
                <input type="hidden" name="state" value="{{ $request->state }}">
                <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
                <input type="hidden" name="auth_token" value="{{ $authToken }}">
                <button class="btn" type="submit">{{ __('Allow') }}</button>
            </form>
            <form method="post" action="{{ route('passport.authorizations.deny') }}">
                @csrf
                @method('DELETE')
                <input type="hidden" name="state" value="{{ $request->state }}">
                <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
                <input type="hidden" name="auth_token" value="{{ $authToken }}">
                <button class="btn secondary" type="submit">{{ __('Deny') }}</button>
            </form>
        </div>
        @endif
    </main>
</div>
@endsection
