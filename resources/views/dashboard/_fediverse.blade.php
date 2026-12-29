@php
    $apOn = \App\Support\ActivityPub\Federation::enabled();
    $apFollowers = \App\Models\Follower::latest('id')->limit(50)->get();
    $apCount = \App\Models\Follower::count();
    $apWaiting = \App\Support\ActivityPub\Outbox::waiting();
    $apSaved = (string) \App\Models\Setting::get('activitypub_username');
@endphp
<div class="card" id="fediverse">
    <h2 style="margin-top:0">{{ __('Mastodon and the fediverse') }} @if ($apCount)<span class="count">{{ $apCount }}</span>@endif</h2>
    <p>{{ __('People on Mastodon, Threads and other fediverse apps can follow your site and see your new posts in their own feeds. Older posts are not sent to them.') }}</p>
    @if ($apOn)
        <label>{{ __('Your address in the fediverse') }}</label>
        <code class="block" id="fedi-own-handle" dir="ltr">{{ \App\Support\ActivityPub\Federation::handle() }}</code>
        <button type="button" class="btn small secondary copy-btn" data-copy="#fedi-own-handle">{{ __('Copy') }}</button>
    @endif
    <form method="post" action="{{ route('dashboard.fediverse') }}" style="margin-top:12px">
        @csrf
        <label class="check"><input type="checkbox" name="activitypub_enabled" value="1" @checked($apOn)> {{ __('Let people follow this site from Mastodon, Threads and other fediverse apps') }}</label>
        <label for="activitypub_username">{{ __('User name') }}</label>
        <input type="text" id="activitypub_username" name="activitypub_username" value="{{ old('activitypub_username', $apSaved !== '' ? $apSaved : \App\Support\ActivityPub\Federation::username()) }}" dir="ltr" pattern="[a-z0-9_]{1,30}" maxlength="30" autocapitalize="off" spellcheck="false">
        <p class="meta" style="margin:4px 0 0">{{ __('Small letters a to z, numbers and _ only. People who already follow you keep following if you change it.') }}</p>
        @error('activitypub_username')<p class="meta" style="color:var(--red,#c00)">{{ $message }}</p>@enderror
        <p><button class="btn" type="submit">{{ __('Save') }}</button></p>
    </form>
    @if ($apOn)
        <form method="post" action="{{ route('dashboard.fediverse.check') }}">
            @csrf
            <button class="btn small secondary" type="submit">{{ __('Check that Mastodon can find this site') }}</button>
        </form>
        @if (session('fedi_check'))
            @php($check = session('fedi_check'))
            <p class="meta" style="color:{{ $check['ok'] ? 'var(--green,#080)' : 'var(--red,#c00)' }}">{{ $check['message'] }}</p>
        @endif
        <h3>{{ trans_choice(':count follower|:count followers', $apCount) }}</h3>
        @if ($apWaiting)
            <p class="meta">{{ trans_choice(':count delivery waiting to be sent|:count deliveries waiting to be sent', $apWaiting) }}</p>
        @endif
        @forelse ($apFollowers as $f)
            <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;padding:6px 0">
                <div style="display:flex;align-items:center;gap:8px;min-width:0">
                    @if ($f->avatar)<img src="{{ $f->avatar }}" alt="" width="32" height="32" style="border-radius:50%;flex-shrink:0" loading="lazy" referrerpolicy="no-referrer">@endif
                    <div style="min-width:0"><strong dir="auto">{{ $f->name ?: $f->username }}</strong>
                        <div class="meta" dir="ltr" style="overflow-wrap:anywhere"><a href="{{ $f->profileUrl() }}" target="_blank" rel="noopener nofollow">{{ $f->handle() }}</a></div></div>
                </div>
                <form method="post" action="{{ route('dashboard.fediverse.remove', $f) }}" onsubmit="return confirm(@js(__('Remove this follower? They stop getting your posts.')))">@csrf<button class="btn small secondary">{{ __('Remove') }}</button></form>
            </div>
        @empty
            <p class="meta">{{ __('No followers yet. Share your address so people can find you.') }}</p>
        @endforelse
    @endif
</div>
