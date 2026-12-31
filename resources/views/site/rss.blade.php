{!! '<'.'?xml version="1.0" encoding="UTF-8"?>' !!}
@php($lang = str_replace('_', '-', app()->getLocale()))
@php($cdata = fn (string $s) => '<![CDATA['.str_replace(']]>', ']]]]><![CDATA[>', $s).']]>')
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:media="http://search.yahoo.com/mrss/">
<channel>
    <title>{{ $settings['site_title'] }}</title>
    <link>{{ url('/') }}</link>
    <description>{{ $settings['site_description'] ?: $settings['site_title'] }}</description>
    <language>{{ $lang }}</language>
    <atom:link href="{{ route('feed') }}" rel="self" type="application/rss+xml"/>
    @if ($posts->isNotEmpty())<lastBuildDate>{{ $posts->first()->published_at->toRssString() }}</lastBuildDate>@endif
    <generator>Ownbook</generator>
    @php($icon = \App\Models\Setting::siteIcon())
    <image>
        <url>{{ $icon[192] }}</url>
        <title>{{ $settings['site_title'] }}</title>
        <link>{{ url('/') }}</link>
    </image>
    @foreach ($posts as $post)
    @php($images = $post->images())
    <item>
        <title>{{ $post->title ?: \Illuminate\Support\Str::limit($post->excerpt(80), 80) }}</title>
        <link>{{ $post->url() }}</link>
        <guid isPermaLink="true">{{ $post->url() }}</guid>
        <pubDate>{{ $post->published_at->toRssString() }}</pubDate>
        @if ($post->user)<dc:creator>{{ $post->user->name }}</dc:creator>@endif
        @if ($post->category)<category>{{ $post->category->name }}</category>@endif
        @foreach ($post->hashtags as $tag)<category>#{{ $tag->name }}</category>
        @endforeach
        <description>{!! $cdata($post->excerpt(500)) !!}</description>
        <content:encoded>{!! $cdata($post->feedHtml()) !!}</content:encoded>
        @if ($images->isNotEmpty())
            @php($first = $images->first())
            <enclosure url="{{ url($first->url()) }}" length="{{ (int) $first->size }}" type="{{ $first->mime }}"/>
            <media:thumbnail url="{{ url($first->url()) }}"@if ($first->width) width="{{ $first->width }}" height="{{ $first->height }}"@endif/>
            @foreach ($images as $img)
            <media:content url="{{ url($img->url()) }}" medium="image" type="{{ $img->mime }}" fileSize="{{ (int) $img->size }}"@if ($img->width) width="{{ $img->width }}" height="{{ $img->height }}"@endif/>
            @endforeach
        @elseif ($video = $post->videos()->first())
            <enclosure url="{{ url($video->url()) }}" length="{{ (int) $video->size }}" type="{{ $video->mime }}"/>
            @if ($video->poster_path)<media:thumbnail url="{{ url($video->posterUrl()) }}"/>@endif
            <media:content url="{{ url($video->url()) }}" medium="video" type="{{ $video->mime }}" fileSize="{{ (int) $video->size }}"@if ($video->duration) duration="{{ $video->duration }}"@endif/>
        @elseif (! empty($post->link_preview['image']))
            <media:thumbnail url="{{ url(asset($post->link_preview['image'])) }}"/>
        @endif
    </item>
    @endforeach
</channel>
</rss>
