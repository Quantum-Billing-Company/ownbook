<div class="card side-links">
    <ul>
        <li><span class="ic" aria-hidden="true">🏠</span><a href="{{ route('home') }}" dir="auto">{{ $siteSettings['site_title'] }}</a></li>
        <li><span class="ic" aria-hidden="true">📡</span><a href="{{ route('feed') }}">{{ __('RSS feed') }}</a></li>
        <li><span class="ic" aria-hidden="true">📱</span><a href="{{ route('reader-app') }}">{{ __('Get the app') }}</a></li>
        <li><span class="ic" aria-hidden="true">⚡</span><a href="{{ route('get-ownbook') }}">{{ __('Powered by Ownbook') }}</a></li>
        <li><span class="ic" aria-hidden="true">🤖</span><div>{{ __('AI assistants:') }}<br><a class="mcp-url" href="{{ url('/mcp') }}" dir="ltr">{{ url('/mcp') }}</a></div></li>
        <li><span class="ic" aria-hidden="true">🌐</span>@include('site._lang_menu', ['where' => 'side'])</li>
    </ul>
</div>
