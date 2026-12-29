{{-- Simple stats: views, reactions and comments per post. Works without JavaScript. --}}
@php($s = $postStats)
@php($periodQuery = fn (array $extra) => route('dashboard', array_filter(['stats_days' => $s['days'], 'stats_sort' => $s['sort'] !== 'views' ? $s['sort'] : null] + $extra, fn ($v) => $v !== null)).'#stats')
@php($periods = [7 => __('7 days'), 30 => __('30 days'), 365 => __('12 months'), 0 => __('All time')])
<div class="card" id="stats">
    <h2 style="margin-top:0">{{ __('Post stats') }}</h2>
    <nav class="react-tabs" aria-label="{{ __('Period') }}">
        @foreach ($periods as $days => $label)
            <a href="{{ $periodQuery(['stats_days' => $days]) }}" @if ($s['days'] === $days) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <div class="stats-totals">
        <div><strong>{{ number_format($s['totals']['views']) }}</strong><span>{{ __('Views') }}</span></div>
        <div><strong>{{ number_format($s['totals']['reactions']) }}</strong><span>{{ __('Reactions') }}</span></div>
        <div><strong>{{ number_format($s['totals']['comments']) }}</strong><span>{{ __('Comments') }}</span></div>
    </div>

    @php($daily = $s['daily'])
    @php($bars = count($daily) > 60 ? collect($daily)->chunk(7, true)->map(fn ($week) => ['from' => array_key_first($week->all()), 'to' => array_key_last($week->all()), 'n' => $week->sum()])->values()->all() : collect($daily)->map(fn ($n, $day) => ['from' => $day, 'to' => $day, 'n' => $n])->values()->all())
    @php($max = max(1, max(array_column($bars, 'n') ?: [0])))
    @if (array_sum(array_column($bars, 'n')) > 0)
        <div class="stats-chart" role="img" aria-label="{{ $s['days'] > 0 ? __('Views per day') : __('Views per day, last 30 days') }}">
            @foreach ($bars as $bar)
                @php($label = \Illuminate\Support\Carbon::parse($bar['from'])->translatedFormat('j M').($bar['to'] !== $bar['from'] ? ' – '.\Illuminate\Support\Carbon::parse($bar['to'])->translatedFormat('j M') : '').': '.trans_choice(':count view|:count views', $bar['n']))
                <span title="{{ $label }}"><i style="block-size:{{ max($bar['n'] > 0 ? 4 : 0, round($bar['n'] / $max * 100)) }}%"></i></span>
            @endforeach
        </div>
        <div class="stats-chart-axis meta"><span>{{ \Illuminate\Support\Carbon::parse($bars[0]['from'])->translatedFormat('j M') }}</span><span>{{ __('Today') }}</span></div>
    @endif

    @if ($s['rows']->isEmpty())
        <p class="meta">{{ __('No published posts yet.') }}</p>
    @else
        @php($sorts = ['views' => __('Most viewed'), 'reactions' => __('Most reactions'), 'comments' => __('Most comments'), 'recent' => __('Newest')])
        <nav class="react-tabs" aria-label="{{ __('Sort') }}">
            @foreach ($sorts as $key => $label)
                <a href="{{ route('dashboard', array_filter(['stats_days' => $s['days'], 'stats_sort' => $key === 'views' ? null : $key], fn ($v) => $v !== null)) }}#stats" @if ($s['sort'] === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        <div class="stats-table-wrap">
            <table class="stats-table">
                <thead><tr>
                    <th>{{ __('Posts') }}</th>
                    <th>{{ __('Views') }}</th>
                    <th>{{ __('Reactions') }}</th>
                    <th>{{ __('Comments') }}</th>
                </tr></thead>
                <tbody>
                @foreach ($s['rows'] as $row)
                    <tr>
                        <td dir="auto"><a href="{{ $row['post']->url() }}">{{ \Illuminate\Support\Str::limit($row['post']->title ?: ($row['post']->excerpt(70) ?: '('.$row['post']->type.')'), 70) }}</a>
                            <div class="meta">{{ $row['post']->published_at?->diffForHumans() }}</div></td>
                        <td><strong>{{ number_format($row['views_period']) }}</strong>@if ($s['days'] > 0 && $row['views'] !== $row['views_period'])<div class="meta">{{ __(':count in all', ['count' => number_format($row['views'])]) }}</div>@endif</td>
                        <td>
                            @if ($row['reactions'] > 0)
                                <a href="{{ route('post.reactions', $row['post']) }}" style="color:inherit" title="{{ collect($row['reaction_counts'])->map(fn ($n, $code) => \App\Support\Reactions::label($code).' '.$n)->implode(', ') }}"><span aria-hidden="true">@foreach (array_slice($row['reaction_counts'], 0, 3, true) as $code => $n){{ \App\Support\Reactions::emoji($code) }}@endforeach</span> {{ number_format($row['reactions']) }}</a>
                            @else
                                0
                            @endif
                        </td>
                        <td>{{ number_format($row['comments']) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @if ($s['limit'] < 100 && $s['published'] > $s['limit'])
            <p><a href="{{ $periodQuery(['stats_all' => 1]) }}">{{ __('Show more posts') }}</a></p>
        @endif
    @endif
    <p class="meta">{{ __('Views are counted on your own site: one view per person per post each day. Search engines, link previews, apps that read your feed and your own visits are not counted. No cookies are set and nothing is sent to anyone else.') }}</p>
</div>
