<aside class="side">
    @if ($sideOwner)
        <div class="card profile-card">
            @if ($sideOwner->avatarUrl())<img class="avatar lg" src="{{ $sideOwner->avatarUrl() }}" alt="{{ $sideOwner->name }}">@else<div class="avatar lg">{{ mb_strtoupper(mb_substr($sideOwner->name, 0, 1)) }}</div>@endif
            <h3 dir="auto">{{ $sideOwner->name }}</h3>
            @if ($sideAbout)
                <p class="meta about" dir="auto">{{ \Illuminate\Support\Str::limit($sideAbout->excerptText(), 220) }} <a href="{{ $sideAbout->url() }}">{{ __('Read more') }}</a></p>
            @endif
            @if ($sideSocial)
                @php($short = ['facebook' => 'f', 'x' => 'X', 'instagram' => 'IG', 'linkedin' => 'in', 'youtube' => '▶', 'tiktok' => 'TT', 'github' => 'GH', 'whatsapp' => 'WA', 'telegram' => 'TG', 'snapchat' => 'SC', 'threads' => '@', 'website' => 'www'])
                <div class="social">
                    @foreach ($sideSocial as $network => $link)
                        <a class="s-{{ $network }}" href="{{ $link }}" target="_blank" rel="me noopener nofollow" title="{{ \App\Models\Setting::SOCIAL[$network] }}" aria-label="{{ \App\Models\Setting::SOCIAL[$network] }}">{{ $short[$network] }}</a>
                    @endforeach
                </div>
            @endif
        </div>
    @endif
    @include('site._fediverse_follow')
    @if ($sidePinned->isNotEmpty())
        <div class="card pinned-list">
            <h3>📌 {{ __('Pinned') }}</h3>
            <ul>
                @foreach ($sidePinned as $pin)
                    <li dir="auto">
                        @php($pinImage = $pin->images()->first()?->url() ?? $pin->videos()->first()?->posterUrl())
                        @if ($pinImage)<img src="{{ $pinImage }}" alt="" loading="lazy">@endif
                        <div><a href="{{ $pin->url() }}">{{ \Illuminate\Support\Str::limit($pin->title ?: $pin->excerpt(90), 90) }}</a>
                            <div class="meta">{{ $pin->published_at?->toFormattedDateString() }}</div>
                            @if (auth()->user()?->is_owner)
                                <form class="unpin" method="post" action="{{ route('post.pin', $pin) }}">@csrf<button type="submit" class="linkbtn" name="action" value="unpin">✕ {{ __('Unpin') }}</button></form>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
    @unless (request()->routeIs('reader-app'))
        <div class="card app-card">
            <h3>{{ __('Read this site in the app') }}</h3>
            <a class="app-card-qr" href="{{ route('reader-app') }}" aria-label="{{ __('Read this site in the app') }}">{{ \App\Support\ReaderApp::qrSvg(132) }}</a>
            <p class="meta">{{ __('Scan with your phone camera or with the app') }}</p>
            @include('site._play_badge')
        </div>
    @endunless
    @if ($siteSettings['show_get_site_box'] ?? true)
        @unless (request()->routeIs('get-ownbook'))
            <div class="card get-site">
                <h3>{{ __('Want a site like this?') }}</h3>
                <p class="meta" style="margin:0">{{ __('Get it here for free.') }}</p>
                <a class="btn small" href="{{ route('get-ownbook') }}">{{ __('Get your free site') }}</a>
            </div>
        @endunless
    @endif
    <div class="card connect">
        <h3>{{ __('Visit with your AI assistant') }}</h3>
        <p class="meta">{{ __('Add this site as a connector in Claude, ChatGPT or another assistant to read, like, comment and share from your chat.') }}</p>
        <code>{{ url('/mcp') }}</code>
    </div>
    @if ($siteSettings['site_description'])
        <div class="card"><h3>{{ __('This site') }}</h3><p class="meta" style="margin:0" dir="auto">{{ $siteSettings['site_description'] }}</p></div>
    @endif
    @if ($sideCategories->isNotEmpty())
        <div class="card">
            <h3>{{ __('Topics') }}</h3>
            <ul>
                @foreach ($sideCategories as $cat)
                    <li><a href="{{ $cat->url() }}">{{ $cat->name }}</a> <span class="meta">({{ $cat->posts_count }})</span></li>
                @endforeach
            </ul>
        </div>
    @endif
    @if ($sideHashtags->isNotEmpty())
        <div class="card tags">
            <h3>{{ __('Hashtags') }}</h3>
            @foreach ($sideHashtags as $tag)
                <a href="{{ $tag->url() }}">#{{ $tag->name }}</a>
            @endforeach
        </div>
    @endif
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
</aside>
