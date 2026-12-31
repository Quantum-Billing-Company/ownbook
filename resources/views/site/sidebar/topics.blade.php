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
