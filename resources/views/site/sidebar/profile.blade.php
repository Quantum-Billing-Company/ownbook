@if ($sideOwner)
    <div class="card profile-card">
        @if ($sideOwner->avatarUrl())<img class="avatar lg" src="{{ $sideOwner->avatarUrl() }}" alt="{{ $sideOwner->name }}">@else<div class="avatar lg">{{ mb_strtoupper(mb_substr($sideOwner->name, 0, 1)) }}</div>@endif
        <h3 dir="auto">{{ $sideOwner->name }}</h3>
        @if ($sideAbout)
            <p class="meta about" dir="auto">{{ \Illuminate\Support\Str::limit($sideAbout->excerptText(), 220) }} <a href="{{ $sideAbout->url() }}">{{ __('Read more') }}</a></p>
        @endif
        @if ($sideSocial)
            @php($short = ['facebook' => 'f', 'x' => 'X', 'instagram' => 'IG', 'linkedin' => 'in', 'youtube' => '▶', 'tiktok' => 'TT', 'github' => 'GH', 'whatsapp' => 'WA', 'telegram' => 'TG', 'snapchat' => 'SC', 'threads' => '@', 'website' => 'www'])
            <div class="social">
                @foreach ($sideSocial as $network => $link)
                    <a class="s-{{ $network }}" href="{{ $link }}" target="_blank" rel="me noopener nofollow" title="{{ \App\Models\Setting::SOCIAL[$network] }}" aria-label="{{ \App\Models\Setting::SOCIAL[$network] }}">{{ $short[$network] }}</a>
                @endforeach
            </div>
        @endif
    </div>
@endif
