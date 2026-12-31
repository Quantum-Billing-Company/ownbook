@unless (request()->routeIs('reader-app'))
    <div class="card app-card">
        <h3>{{ __('Read this site in the app') }}</h3>
        <a class="app-card-qr" href="{{ route('reader-app') }}" aria-label="{{ __('Read this site in the app') }}">{{ \App\Support\ReaderApp::qrSvg(132) }}</a>
        <p class="meta">{{ __('Scan with your phone camera or with the app') }}</p>
        @include('site._play_badge')
    </div>
@endunless
