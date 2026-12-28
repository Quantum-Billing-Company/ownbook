{{-- Google Play badge for the Ownbook Reader app (App\Support\ReaderApp). --}}
<a class="play-badge" href="{{ \App\Support\ReaderApp::playUrl() }}" target="_blank" rel="noopener" dir="ltr">
    <svg viewBox="0 0 24 26" width="22" height="24" aria-hidden="true"><path fill="#34a853" d="M1 1.2 13.3 13 1 24.8c-.4-.3-.6-.8-.6-1.4V2.6c0-.6.2-1.1.6-1.4z"/><path fill="#fbbc04" d="m17.4 17.1-4.1-4.1 4.1-4.1 4.6 2.6c1.3.8 1.3 2.2 0 3z"/><path fill="#ea4335" d="M17.4 17.1 13.3 13 1 24.8c.5.4 1.2.5 2 .1z"/><path fill="#4285f4" d="M17.4 8.9 3 .9C2.2.5 1.5.6 1 1.2L13.3 13z"/></svg>
    <span><small>{{ __('Get it on') }}</small>Google Play</span>
</a>
