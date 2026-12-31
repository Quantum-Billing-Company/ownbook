@if ($sideHashtags->isNotEmpty())
    <div class="card tags">
        <h3>{{ __('Hashtags') }}</h3>
        @foreach ($sideHashtags as $tag)
            <a href="{{ $tag->url() }}">#{{ $tag->name }}</a>
        @endforeach
    </div>
@endif
