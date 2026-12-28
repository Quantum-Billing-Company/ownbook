<aside class="side">
    @if ($sidePinned->isNotEmpty())
        <div class="card pinned-list">
            <h3>📌 Pinned</h3>
            <ul>
                @foreach ($sidePinned as $pin)
                    <li dir="auto">
                        @if ($pin->images()->isNotEmpty())<img src="{{ $pin->images()->first()->url() }}" alt="" loading="lazy">@endif
                        <div><a href="{{ $pin->url() }}">{{ \Illuminate\Support\Str::limit($pin->title ?: $pin->excerpt(90), 90) }}</a>
                            <div class="meta">{{ $pin->published_at?->toFormattedDateString() }}</div></div>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
    <div class="card connect">
        <h3>Visit with your AI assistant</h3>
        <p class="meta">Add this site as a connector in Claude, ChatGPT or another assistant to read, like, comment and share from your chat.</p>
        <code>{{ url('/mcp') }}</code>
    </div>
    @if ($siteSettings['site_description'])
        <div class="card"><h3>About</h3><p class="meta" style="margin:0">{{ $siteSettings['site_description'] }}</p></div>
    @endif
    @if ($sideCategories->isNotEmpty())
        <div class="card">
            <h3>Topics</h3>
            <ul>
                @foreach ($sideCategories as $cat)
                    <li><a href="{{ $cat->url() }}">{{ $cat->name }}</a> <span class="meta">({{ $cat->posts_count }})</span></li>
                @endforeach
            </ul>
        </div>
    @endif
    @if ($sideHashtags->isNotEmpty())
        <div class="card tags">
            <h3>Hashtags</h3>
            @foreach ($sideHashtags as $tag)
                <a href="{{ $tag->url() }}">#{{ $tag->name }}</a>
            @endforeach
        </div>
    @endif
</aside>
