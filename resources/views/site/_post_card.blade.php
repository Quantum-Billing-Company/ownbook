@php($full = $full ?? false)
@php($images = $post->images())
@php($videos = $post->videos())
@php($audios = $post->audios())
@php($docs = $post->files())
@php($embed = $post->embed())
@php($preview = $post->link_preview)
@php($sourceLink = $post->sourceLink())
<article class="card" id="post-{{ $post->id }}">
    <div class="post-head">
        @if ($post->user?->avatarUrl())<img class="avatar" src="{{ $post->user->avatarUrl() }}" alt="">@else<div class="avatar">{{ mb_strtoupper(mb_substr($post->user?->name ?? 'O', 0, 1)) }}</div>@endif
        <div>
            <div><strong>{{ $post->user?->name }}</strong>
                @if ($post->category) · <a href="{{ $post->category->url() }}" class="chip">{{ $post->category->name }}</a> @endif
                @if ($post->status === 'draft') <span class="badge draft">{{ __('Draft · only you can see it') }}</span>
                @elseif ($post->isScheduled()) <span class="badge draft">{{ __('Scheduled · :date', ['date' => $post->published_at->translatedFormat('j M Y, H:i')]) }}</span> @endif
                @if ($post->isPinned()) <span class="badge pinned">📌 {{ __('Pinned') }}</span> @endif
            </div>
            <div class="meta"><a href="{{ $post->url() }}" style="color:inherit">{{ $post->published_at?->diffForHumans() ?? __('Not published') }}</a>
                @if ($sourceLink && ($siteSettings['show_source_link'] ?? true)) · <a href="{{ $sourceLink['url'] }}" rel="nofollow noopener" target="_blank" style="color:inherit">{{ __('from :site', ['site' => $sourceLink['site']]) }}</a>@endif</div>
        </div>
    </div>

    @if ($post->title)
        <h2 class="post-title" dir="auto">@if ($full){{ $post->title }}@else<a href="{{ $post->url() }}" style="color:inherit">{{ $post->title }}</a>@endif</h2>
    @endif

    @if ($post->body)
        <div class="post-body {{ $post->isHtml() ? 'article-body' : '' }}" dir="auto">
            @if ($full || mb_strlen($post->plainText()) < 900)
                {{ $post->bodyHtml() }}
            @else
                <p>{!! nl2br(e($post->excerptWithLines(500))) !!} <a href="{{ $post->url() }}">{{ __('Read more') }}</a></p>
            @endif
        </div>
    @endif

    @if ($embed)
        {{ \App\Support\Embed::html($embed) }}
    @elseif ($post->link_url)
        <a class="preview" href="{{ $post->link_url }}" rel="nofollow noopener" target="_blank">
            @if (!empty($preview['image']))<img src="{{ asset($preview['image']) }}" alt="" loading="lazy">@endif
            <div class="pv" dir="auto">
                <div class="site">{{ $preview['site_name'] ?? parse_url($post->link_url, PHP_URL_HOST) }}</div>
                <div class="pt">{{ $preview['title'] ?? $post->link_url }}</div>
                @if (!empty($preview['description']))<div class="pd">{{ \Illuminate\Support\Str::limit($preview['description'], 200) }}</div>@endif
            </div>
        </a>
    @endif

    @if ($images->isNotEmpty())
        @php($shown = $full ? $images : $images->take(4))
        <div class="media {{ $shown->count() > 1 ? 'multi' : '' }} {{ $shown->count() === 3 ? 'n3' : '' }}">
            @foreach ($shown as $i => $img)
                <a href="{{ $img->url() }}" target="_blank" rel="noopener" style="position:relative">
                    <img src="{{ $img->url() }}" alt="{{ $img->original_name }}" loading="lazy" @if ($img->width) width="{{ $img->width }}" height="{{ $img->height }}" @endif>
                    @if (! $full && $i === 3 && $images->count() > 4)<span style="position:absolute;inset:0;background:rgba(0,0,0,.45);color:#fff;font-size:1.8rem;font-weight:700;display:flex;align-items:center;justify-content:center;border-radius:8px">+{{ $images->count() - 4 }}</span>@endif
                </a>
            @endforeach
        </div>
    @endif

    {{-- The web server sends the file itself, so the browser streams only what is watched. --}}
    @foreach ($videos as $video)
        <video class="video" src="{{ $video->url() }}" controls playsinline preload="{{ $video->poster_path ? 'none' : 'metadata' }}" @if ($video->poster_path) poster="{{ $video->posterUrl() }}" @endif @if ($video->width && $video->height) width="{{ $video->width }}" height="{{ $video->height }}" @endif aria-label="{{ $video->original_name ?: __('Video') }}"></video>
    @endforeach

    @foreach ($audios as $audio)
        <div class="audio-row">
            <div class="meta">🎙 {{ $audio->original_name ?: __('Audio') }}</div>
            <audio class="audio" src="{{ $audio->url() }}" controls preload="metadata"></audio>
        </div>
    @endforeach

    @if ($docs->isNotEmpty())
        <ul class="files" dir="auto">
            @foreach ($docs as $doc)
                <li><a href="{{ $doc->url() }}" @if ($doc->extension() === 'pdf') target="_blank" rel="noopener" @endif>
                    <span class="ext">{{ $doc->extension() }}</span>
                    <span style="flex:1">{{ $doc->original_name }}</span>
                    <span class="meta">{{ $doc->humanSize() }}</span>
                </a></li>
            @endforeach
        </ul>
    @endif

    @if ($full && auth()->user()?->is_owner && $post->attachments->isNotEmpty())
        <details class="remove-files"><summary class="meta">{{ __('Remove a picture or file') }}</summary>
            @foreach ($post->attachments as $att)
                <form method="post" action="{{ route('attachment.delete', $att) }}" onsubmit="return confirm(@js(__('Remove this from the post? The file is deleted.')))">
                    @csrf @method('DELETE')
                    <span class="meta">{{ $att->kind === 'image' ? __('Picture') : ($att->kind === 'video' ? __('Video') : ($att->kind === 'audio' ? __('Audio') : __('File'))) }} {{ $loop->iteration }}: {{ $att->original_name ?: basename($att->path) }}</span>
                    <button type="submit" class="link-danger">{{ __('Remove') }}</button>
                </form>
            @endforeach
        </details>
    @endif

    @if ($post->hashtags->isNotEmpty())
        <div class="tags">
            @foreach ($post->hashtags as $tag)<a href="{{ $tag->url() }}">#{{ $tag->name }}</a>@endforeach
        </div>
    @endif

    @if ($sourceLink && ($siteSettings['show_source_link'] ?? true))
        <p class="source-link"><a href="{{ $sourceLink['url'] }}" rel="nofollow noopener" target="_blank">↗ {{ __('See the original post on :site', ['site' => $sourceLink['site']]) }}</a></p>
    @endif

    <div class="stats">
        @php($reactionCounts = $post->reactionCounts())
        @if ($reactionCounts !== [])
            @php($reactionSummary = collect($reactionCounts)->map(fn ($n, $code) => \App\Support\Reactions::label($code).' '.$n)->implode(', '))
            @php($isOwner = (bool) auth()->user()?->is_owner)
            <{{ $isOwner ? 'a' : 'span' }} class="react-summary" @if ($isOwner) href="{{ route('post.reactions', $post) }}" @endif title="{{ $isOwner ? __('See who reacted').': ' : '' }}{{ $reactionSummary }}">
                <span class="react-icons" aria-hidden="true">@foreach (array_slice($reactionCounts, 0, 3, true) as $code => $n)<span>{{ \App\Support\Reactions::emoji($code) }}</span>@endforeach</span>
                <span class="visually-hidden">{{ $reactionSummary }}</span><span aria-hidden="true">{{ array_sum($reactionCounts) }}</span>
            </{{ $isOwner ? 'a' : 'span' }}>
        @endif
        @auth
            @if ($siteSettings['likes_enabled'] ?? true)
                @php($myReaction = $post->reactionBy(auth()->user()))
                <form class="like-form" method="post" action="{{ route('post.like', $post) }}">@csrf<span class="react-wrap"><button type="submit" class="react-main{{ $myReaction ? ' reacted r-'.$myReaction : '' }}" aria-pressed="{{ $myReaction ? 'true' : 'false' }}" title="{{ $myReaction ? __('Remove your reaction') : __('Like') }}">{{ \App\Support\Reactions::emoji($myReaction ?? 'like') }} {{ \App\Support\Reactions::label($myReaction ?? 'like') }}</button><span class="react-picker" role="group" aria-label="{{ __('Reactions') }}">@foreach (\App\Support\Reactions::ALL as $code => [$emoji])<button type="submit" name="reaction" value="{{ $code }}" title="{{ \App\Support\Reactions::label($code) }}" aria-label="{{ \App\Support\Reactions::label($code) }}"@if ($myReaction === $code) aria-pressed="true"@endif>{{ $emoji }}</button>@endforeach</span></span></form>
            @endif
        @endauth
        @if ($reactionCounts === [] && ! auth()->check())
            <span>👍 0</span>
        @endif
        <a href="{{ $post->url() }}#comments" style="color:inherit">💬 {{ trans_choice(':count comment|:count comments', $post->comments_count) }}</a>
        <span>↗ {{ trans_choice(':count share|:count shares', $post->shares_count) }}</span>
        @if (auth()->user()?->is_owner && $post->isPublished())
            <a href="{{ route('dashboard') }}#stats" style="color:inherit" title="{{ __('Only you can see this. People who opened this post, once a day each.') }}">👁 {{ trans_choice(':count view|:count views', (int) $post->views_count) }}</a>
        @endif
        @if (auth()->user()?->is_owner)
            <form class="delete-form" method="post" action="{{ route('post.publish', $post) }}" style="margin-inline-start:auto">
                @csrf
                @if ($post->isPublished())
                    <button type="submit" class="linkbtn" name="action" value="draft">{{ __('Move to drafts') }}</button>
                @else
                    <button type="submit" class="btn small" name="action" value="publish">{{ $post->isScheduled() ? __('Publish now') : __('Publish') }}</button>
                @endif
            </form>
            <form class="delete-form" method="post" action="{{ route('post.pin', $post) }}">
                @csrf
                <button type="submit" class="linkbtn" name="action" value="{{ $post->isPinned() ? 'unpin' : 'pin' }}">{{ $post->isPinned() ? __('Unpin') : __('Pin to sidebar') }}</button>
            </form>
            <a class="linkbtn" href="{{ route('post.edit', $post) }}">✏️ {{ __('Edit') }}</a>
            <form class="delete-form" method="post" action="{{ route('post.delete', $post) }}" onsubmit="return confirm(@js(__('Delete this post with its comments, likes and files? This cannot be undone.')))">
                @csrf @method('DELETE')
                <button type="submit" class="link-danger">{{ __('Delete post') }}</button>
            </form>
        @endif
    </div>
</article>
