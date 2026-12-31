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
