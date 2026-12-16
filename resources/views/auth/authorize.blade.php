@extends('layouts.app', ['title' => 'Allow access'])

@section('body')
<div class="layout single">
    <main class="card" style="max-width:480px;margin:0 auto">
        @if (! $user->is_owner)
        <h1 style="margin-top:0">Owner access only</h1>
        <p>{{ $client->name }} asked for owner access to {{ $siteSettings['site_title'] }}, but you are signed in as a member. Only the site owner can connect an assistant here. Visitors' assistants use {{ url('/mcp') }} without signing in.</p>
        <form method="post" action="{{ route('passport.authorizations.deny') }}">
            @csrf
            @method('DELETE')
            <input type="hidden" name="state" value="{{ $request->state }}">
            <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
            <input type="hidden" name="auth_token" value="{{ $authToken }}">
            <button class="btn secondary" type="submit">Go back</button>
        </form>
        @else
        <h1 style="margin-top:0">Allow {{ $client->name }} to manage your site?</h1>
        <p><strong>{{ $client->name }}</strong> is asking for owner access to {{ $siteSettings['site_title'] }}. It will be able to publish, edit and delete posts and pages, reply to comments, moderate comments and change settings for you.</p>
        @php($redirect = request()->query('redirect_uri', $client->redirect_uris[0] ?? null))
        @if ($redirect)<p class="meta">After you choose, you go back to: {{ $redirect }}</p>@endif
        <p class="meta">Signed in as {{ $user->name }} ({{ $user->email }}). You can remove this access later from the dashboard.</p>
        <div style="display:flex;gap:10px">
            <form method="post" action="{{ route('passport.authorizations.approve') }}">
                @csrf
                <input type="hidden" name="state" value="{{ $request->state }}">
                <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
                <input type="hidden" name="auth_token" value="{{ $authToken }}">
                <button class="btn" type="submit">Allow</button>
            </form>
            <form method="post" action="{{ route('passport.authorizations.deny') }}">
                @csrf
                @method('DELETE')
                <input type="hidden" name="state" value="{{ $request->state }}">
                <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
                <input type="hidden" name="auth_token" value="{{ $authToken }}">
                <button class="btn secondary" type="submit">Deny</button>
            </form>
        </div>
        @endif
    </main>
</div>
@endsection
