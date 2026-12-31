@extends('layouts.app', ['title' => __('Pages')])

@section('body')
<div class="layout single">
    <main>
        @if (session('status'))<div class="alert ok">{{ __(session('status')) }}</div>@endif
        <div class="card">
            <p class="meta" style="margin:0"><a href="{{ route('dashboard') }}">{{ __('Dashboard') }}</a></p>
            <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
                <h1 style="margin:0">{{ __('Pages') }}</h1>
                <a class="btn" href="{{ route('pages.create') }}">+ {{ __('New page') }}</a>
            </div>
            <p class="meta">{{ __('Make pages such as About us, Jobs or Privacy policy, and choose where their links show. Links follow the order of this list.') }}</p>
            @if ($starters)
                <p class="tags">{{ __('Start with:') }}
                    @foreach ($starters as $slug => [$title])<a href="{{ route('pages.create', ['start' => $slug]) }}">+ {{ __($title) }}</a> @endforeach
                </p>
            @endif
            @forelse ($pages as $p)
                @php($places = array_keys(array_filter([__('Header') => $p->show_in_menu, __('Sidebar') => $p->show_in_sidebar, __('Footer') => $p->show_in_footer])))
                <div class="draft-row">
                    <div class="draft-main" dir="auto">
                        <a href="{{ $p->url() }}"><strong>{{ $p->title }}</strong></a>
                        @unless ($p->is_published)<span class="badge draft">{{ __('Draft') }}</span>@endunless
                        <div class="meta">{{ $places ? implode(' · ', $places) : __('Not linked') }}</div>
                    </div>
                    <form method="post" action="{{ route('pages.move', $p) }}" style="display:flex;gap:10px">@csrf
                        @unless ($loop->first)<button class="linkbtn" name="action" value="up" title="{{ __('Move up') }}" aria-label="{{ __('Move up') }}: {{ $p->title }}">↑</button>@endunless
                        @unless ($loop->last)<button class="linkbtn" name="action" value="down" title="{{ __('Move down') }}" aria-label="{{ __('Move down') }}: {{ $p->title }}">↓</button>@endunless
                    </form>
                    <a class="btn small secondary" href="{{ route('pages.edit', $p) }}">{{ __('Edit') }}</a>
                    <form method="post" action="{{ route('page.delete', $p) }}" onsubmit="return confirm(@js(__('Delete this page? This cannot be undone.')))">@csrf @method('DELETE')<button class="link-danger">{{ __('Delete') }}</button></form>
                </div>
            @empty
                <p class="meta">{{ __('No pages yet.') }}</p>
            @endforelse
        </div>
    </main>
</div>
@endsection
