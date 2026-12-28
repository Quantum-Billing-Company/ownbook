{{-- Language menu. $where: "top" (header, opens down), "side" (sidebar) or "foot" (footer, opens up). --}}
@php($obLocale = app()->getLocale())
<details class="lang-menu lang-{{ $where ?? 'foot' }}">
    <summary title="{{ __('Language') }}"><span aria-hidden="true">🌐</span> {{ \App\Support\Locales::ALL[$obLocale][1] ?? 'English' }}</summary>
    <ul>
        @foreach (\App\Support\Locales::ALL as $code => $lang)
            <li><a href="{{ route('locale.switch', $code) }}" lang="{{ \App\Support\Locales::htmlLang($code) }}" rel="nofollow" @if ($code === $obLocale) aria-current="true" @endif>{{ $lang[1] }}</a></li>
        @endforeach
    </ul>
</details>
