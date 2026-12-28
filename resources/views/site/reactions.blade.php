@extends('layouts.app', ['title' => __('Who reacted')])

@section('body')
<div class="layout single">
    <main class="card">
        <p class="meta"><a href="{{ $post->url() }}">← {{ __('Back to the post') }}</a></p>
        <h2 style="margin-top:0" dir="auto">{{ $post->title ?: $post->excerpt(80) }}</h2>
        <h3>{{ __('Who reacted') }}</h3>

        @if ($counts === [])
            <p class="meta">{{ __('No reactions yet.') }}</p>
        @else
            <nav class="react-tabs">
                <a href="{{ route('post.reactions', $post) }}" @if (! $filter) aria-current="page" @endif>{{ __('All') }} {{ array_sum($counts) }}</a>
                @foreach ($counts as $code => $n)
                    <a href="{{ route('post.reactions', [$post, 'r' => $code]) }}" title="{{ \App\Support\Reactions::label($code) }}" @if ($filter === $code) aria-current="page" @endif>{{ \App\Support\Reactions::emoji($code) }} {{ $n }}</a>
                @endforeach
            </nav>
            <ul class="react-people">
                @forelse ($rows as $row)
                    <li>
                        <span class="react-badge" title="{{ \App\Support\Reactions::label($row->reaction) }}">{{ \App\Support\Reactions::emoji($row->reaction) }}</span>
                        <span dir="auto">
                            @if (str_starts_with($row->fingerprint, 'u'))
                                {{ $ownerName }} <span class="badge">{{ __('Owner') }}</span>
                            @elseif ($row->visitor)
                                {{ $row->visitor->display_name ?: __('Anonymous') }}@if ($row->visitor->username) <span class="meta">{{ '@'.$row->visitor->username }}</span>@endif
                            @else
                                {{ __('Anonymous visitor') }}
                            @endif
                        </span>
                        <span class="meta" style="margin-inline-start:auto">{{ \App\Support\Reactions::label($row->reaction) }} · {{ $row->updated_at->diffForHumans() }}</span>
                    </li>
                @empty
                    <li class="meta">{{ __('No reactions yet.') }}</li>
                @endforelse
            </ul>
            @if ($rows->hasPages())
                <p class="meta">
                    @if ($rows->previousPageUrl())<a href="{{ $rows->previousPageUrl() }}">{{ __('Newer') }}</a>@endif
                    @if ($rows->nextPageUrl()) <a href="{{ $rows->nextPageUrl() }}" style="margin-inline-start:12px">{{ __('Older') }}</a>@endif
                </p>
            @endif
        @endif
    </main>
</div>
@endsection
