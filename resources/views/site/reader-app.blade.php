@extends('layouts.app', ['title' => __('Read this site in the app')])

@section('body')
<div class="layout">
    <main>
        <article class="card reader-app">
            <h1 style="margin-top:0">{{ __('Read this site in the app') }}</h1>
            <p>{{ __('Get the free Ownbook Reader app for Android. It shows the posts of this site and other Ownbook sites in one place, even offline.') }}</p>
            <div class="app-qr-row">
                <figure class="app-qr">
                    {{ \App\Support\ReaderApp::qrSvg(220) }}
                    <figcaption class="meta">{{ __('Scan with your phone camera or with the app') }}</figcaption>
                </figure>
                <div class="app-actions">
                    @include('site._play_badge')
                    <a class="btn" href="{{ \App\Support\ReaderApp::openLink() }}">{{ __('Open in the app') }}</a>
                    <p class="meta">{{ __('Already have the app? Tap Open in the app, or scan the code from the app\'s menu.') }}</p>
                </div>
            </div>
            <p class="meta" style="margin-bottom:4px">{{ __('Feed address for any feed reader:') }}</p>
            <code class="block" dir="ltr">{{ route('feed') }}</code>
        </article>
        <div class="card">
            <h3 style="margin-top:0">{{ __('Want a site like this? It\'s free.') }}</h3>
            <p class="meta" style="margin:0 0 10px">{{ __('Ownbook is the free software this site runs on.') }}</p>
            <a class="btn small" href="{{ route('get-ownbook') }}">{{ __('Get your own free site') }}</a>
        </div>
    </main>
    @include('site._sidebar')
</div>
@endsection
