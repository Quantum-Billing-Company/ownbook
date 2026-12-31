@if ($sidePages->isNotEmpty())
    <div class="card">
        <h3>{{ __('Pages') }}</h3>
        <ul>
            @foreach ($sidePages as $sidePage)
                <li dir="auto"><a href="{{ $sidePage->url() }}">{{ $sidePage->title }}</a></li>
            @endforeach
        </ul>
    </div>
@endif
