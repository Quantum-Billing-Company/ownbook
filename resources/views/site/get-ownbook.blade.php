@extends('layouts.app', ['title' => __('Get your own Ownbook site, free')])

@section('body')
<div class="layout">
    <main>
        <article class="card get-ownbook">
            <h1 style="margin-top:0">{{ __('Want a site like this? It\'s free.') }}</h1>
            <p>{{ __('Ownbook is the free software this site runs on. It gives you your own social site, like a Facebook profile, at your own web address. You host it yourself and run it with your AI assistant. There is no subscription and no company in the middle.') }}</p>

            <h2>{{ __('What you need') }}</h2>
            <ul>
                <li>{{ __('Web hosting with PHP and MySQL (most shared hosting works)') }}</li>
                <li>{{ __('A domain or subdomain with HTTPS') }}</li>
                <li>{{ __('About 15 minutes') }}</li>
            </ul>

            <h2>{{ __('How to get it') }}</h2>
            <ol class="steps">
                <li>{{ __('Download the latest Ownbook zip from the releases page.') }}</li>
                <li>{{ __('Upload it to your hosting, extract it and point your domain at its public folder.') }}</li>
                <li>{{ __('Open your site\'s address followed by /install/ and follow the steps.') }}</li>
                <li>{{ __('Connect your AI assistant (Claude, ChatGPT or another) and start posting.') }}</li>
            </ol>

            <p class="get-buttons">
                <a class="btn" href="https://github.com/Quantum-Billing-Company/ownbook/releases/latest" target="_blank" rel="noopener">{{ __('Download Ownbook') }}</a>
                <a class="btn secondary" href="https://quantum-billing-company.github.io/ownbook/install.html" target="_blank" rel="noopener">{{ __('Read the install guide') }}</a>
                <a class="btn secondary" href="https://quantum-billing-company.github.io/ownbook/" target="_blank" rel="noopener">{{ __('Project website') }}</a>
            </p>
            <p class="meta">{{ __('Moving from Facebook, X, Instagram or Threads? The Ownbook Post Copier extension copies your old posts to your new site.') }}</p>
        </article>
    </main>
    @include('site._sidebar')
</div>
@endsection
