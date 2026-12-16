{!! '<'.'?xml version="1.0" encoding="UTF-8"?>' !!}
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">
<channel>
    <title>{{ $settings['site_title'] }}</title>
    <link>{{ url('/') }}</link>
    <description>{{ $settings['site_description'] }}</description>
    <atom:link href="{{ route('feed') }}" rel="self" type="application/rss+xml"/>
    @foreach ($posts as $post)
    <item>
        <title>{{ $post->title ?: \Illuminate\Support\Str::limit($post->excerpt(80), 80) }}</title>
        <link>{{ $post->url() }}</link>
        <guid isPermaLink="true">{{ $post->url() }}</guid>
        <pubDate>{{ $post->published_at->toRssString() }}</pubDate>
        @if ($post->category)<category>{{ $post->category->name }}</category>@endif
        <description>{{ $post->excerpt(500) }}</description>
    </item>
    @endforeach
</channel>
</rss>
