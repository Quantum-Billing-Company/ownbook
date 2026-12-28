@extends('layouts.app', ['title' => __('Your account')])

@section('body')
<div class="layout single">
    <main class="card" style="max-width:560px;margin:0 auto">
        <h1 style="margin-top:0">{{ $user->name }}</h1>
        @if (session('status'))<div class="alert ok">{{ __(session('status')) }}</div>@endif
        @if ($errors->any())<div class="alert err">{{ __($errors->first()) }}</div>@endif
        <table>
            <tr><td>{{ __('Email') }}</td><td>{{ $user->email }}</td></tr>
            <tr><td>{{ __('Account') }}</td><td>{{ $user->is_owner ? __('Site owner') : __('Member') }}</td></tr>
            @if ($user->visitor?->username)<tr><td>{{ __('Reserved name') }}</td><td>{{ '@'.$user->visitor->username }}</td></tr>@endif
            <tr><td>{{ __('Two-factor sign-in') }}</td><td>{{ $user->hasTwoFactor() ? __('On since :date', ['date' => $user->two_factor_confirmed_at->translatedFormat('j M Y')]) : __('Set up at next sign-in') }}</td></tr>
            <tr><td>{{ __('Recovery codes left') }}</td><td>{{ count($user->two_factor_recovery_codes ?? []) }}</td></tr>
        </table>
        <h3>{{ __('Profile picture') }}</h3>
        <div class="avatar-edit">
            @if ($user->avatarUrl())<img class="avatar lg" src="{{ $user->avatarUrl() }}" alt="">@else<div class="avatar lg">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</div>@endif
            <div>
                <form method="post" action="{{ route('account.avatar') }}" enctype="multipart/form-data">
                    @csrf
                    <input type="file" name="avatar" accept="image/jpeg,image/png,image/webp,image/gif" required>
                    <p class="meta">{{ __('JPEG, PNG, WebP or GIF, up to 10 MB. It is cut to a square, and location data is removed.') }}</p>
                    <p><button class="btn secondary" type="submit">{{ __('Upload picture') }}</button></p>
                </form>
                @if ($user->avatarUrl())
                    <form method="post" action="{{ route('account.avatar.remove') }}" onsubmit="return confirm(@js(__('Remove your profile picture?')))">@csrf @method('DELETE')<button type="submit" class="link-danger">{{ __('Remove picture') }}</button></form>
                @endif
            </div>
        </div>
        <h3>{{ __('Your name') }}</h3>
        <p class="meta">{{ $user->is_owner ? __('Shown on your posts and comments.') : __('Shown on your comments.') }}</p>
        <form method="post" action="{{ route('account.name') }}">
            @csrf
            <label for="name">{{ __('Name') }}</label>
            <input type="text" id="name" name="name" value="{{ old('name', $user->name) }}" required minlength="2" maxlength="60" autocomplete="name" dir="auto">
            <p><button class="btn secondary" type="submit">{{ __('Save name') }}</button></p>
        </form>
        <h3>{{ __('New recovery codes') }}</h3>
        <p class="meta">{{ __('Makes 8 new one-time codes for signing in without your phone. The old ones stop working.') }}</p>
        <form method="post" action="{{ route('account.recovery.new') }}">
            @csrf
            <label for="password">{{ __('Your password') }}</label>
            <input type="password" id="password" name="password" required autocomplete="current-password">
            <p><button class="btn secondary" type="submit">{{ __('Make new codes') }}</button></p>
        </form>
    </main>
</div>
@endsection
