<!DOCTYPE html>
@php($obLocale = app()->getLocale())
<html lang="{{ \App\Support\Locales::htmlLang($obLocale) }}" dir="{{ \App\Support\Locales::direction($obLocale) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @php($siteIcon = \App\Models\Setting::siteIcon())
    @if ($siteIcon['custom'])
        <link rel="icon" href="{{ $siteIcon[32] }}" sizes="32x32" type="image/png">
        <link rel="icon" href="{{ $siteIcon[192] }}" sizes="192x192" type="image/png">
    @else
        <link rel="icon" href="{{ $siteIcon[32] }}" sizes="any">
        <link rel="icon" href="{{ $siteIcon['svg'] }}" type="image/svg+xml">
    @endif
    <link rel="apple-touch-icon" href="{{ $siteIcon[180] }}">
    <title>{{ isset($title) ? $title.' · ' : '' }}{{ $siteSettings['site_title'] }}</title>
    <meta name="description" content="{{ $metaDescription ?? $siteSettings['site_description'] }}">
    <link rel="alternate" type="application/rss+xml" title="{{ $siteSettings['site_title'] }}" href="{{ route('feed') }}">
    <link rel="canonical" href="{{ $canonical ?? url()->current() }}">
    @if (! empty($noindex))<meta name="robots" content="noindex, follow">@endif
    @stack('head')
    @php($obFont = \App\Support\Fonts::current($siteSettings['site_font'] ?? null))
    @php($obFontSize = \App\Support\Fonts::size($siteSettings['font_size'] ?? 16))
    @php($obLineHeight = \App\Support\Fonts::lineHeight($siteSettings['line_height'] ?? '1.5'))
    @if (\App\Support\Fonts::ALL[$obFont][1])<link rel="preload" href="{{ asset('fonts/'.$obFont.'/'.$obFont.'-regular.woff2') }}" as="font" type="font/woff2" crossorigin>@endif
    <style>
        {!! \App\Support\Fonts::faceCss($obFont) !!}
        :root { --blue:#1877f2; --bg:#f0f2f5; --card:#fff; --text:#1c1e21; --muted:#65676b; --line:#e4e6eb; --green:#2e7d32; --amber:#b26a00; }
        * { box-sizing: border-box; }
        html { font-size: {{ $obFontSize }}px; }
        body { margin:0; font-family: {!! \App\Support\Fonts::stack($obFont) !!}; background:var(--bg); color:var(--text); line-height:{{ $obLineHeight }}; }
        button, input, select, textarea { font-family: inherit; }
        a { color: var(--blue); text-decoration: none; }
        a:hover { text-decoration: underline; }
        header.top { background:var(--card); border-bottom:1px solid var(--line); position:sticky; top:0; z-index:10; }
        header.top .inner { max-width:1100px; margin:0 auto; display:flex; align-items:center; gap:16px; padding:10px 16px; flex-wrap:wrap; }
        .brand { font-weight:700; font-size:1.3rem; color:var(--blue); display:inline-flex; align-items:center; gap:8px; }
        .brand:hover { text-decoration:none; }
        .brand-icon { width:32px; height:32px; border-radius:7px; object-fit:cover; flex-shrink:0; }
        nav.menu { display:flex; gap:14px; flex-wrap:wrap; }
        nav.menu a { color:var(--text); font-weight:500; }
        form.search { margin-inline-start:auto; }
        form.search input { border:none; background:var(--bg); border-radius:20px; padding:8px 14px; min-width:220px; }
        .layout { max-width:1100px; margin:20px auto; padding:0 16px; display:grid; grid-template-columns: 1fr 300px; gap:20px; }
        .layout.single { grid-template-columns: 1fr; max-width:760px; }
        @media (max-width: 860px) { .layout { grid-template-columns: 1fr; } }
        /* Wider on big screens */
        @media (min-width: 1400px) { header.top .inner, .layout { max-width:1320px; } .layout { grid-template-columns: 1fr 340px; gap:24px; } .layout.single { max-width:860px; } }
        @media (min-width: 1800px) { header.top .inner, .layout { max-width:1560px; } .layout { grid-template-columns: 1fr 380px; } .layout.single { max-width:960px; } }
        .pinned-list ul { list-style:none; margin:0; padding:0; }
        .pinned-list li { display:flex; gap:10px; align-items:flex-start; padding:6px 0; border-bottom:1px solid var(--line); }
        .pinned-list li:last-child { border-bottom:0; }
        .pinned-list img { width:48px; height:48px; object-fit:cover; border-radius:6px; flex-shrink:0; }
        .badge.pinned { background:#fff4e5; color:var(--amber); }
        .badge.draft { background:#fdecea; color:#b3261e; }
        .count { display:inline-block; background:#b3261e; color:#fff; border-radius:10px; font-size:.75rem; padding:0 7px; vertical-align:middle; }
        .draft-row { display:flex; gap:8px; align-items:center; padding:8px 0; border-bottom:1px solid var(--line); }
        .draft-row .draft-main { flex:1; min-width:0; }
        .draft-row form { margin:0; }
        .drafts-note { background:#fff8e1; }
        .pin-row { display:flex; gap:8px; align-items:center; padding:4px 0; border-bottom:1px solid var(--line); font-size:.9rem; }
        .pin-row a { flex:1; min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        .pin-row form { display:flex; gap:6px; margin:0; }
        .pin-n { color:var(--muted); width:1.2em; }
        h4.set-group { margin:14px 0 2px; font-size:.85rem; color:var(--muted); text-transform:uppercase; letter-spacing:.03em; }
        .guest-comment .row2 { display:grid; grid-template-columns:1fr 1fr; gap:10px; }
        @media (max-width: 600px) { .guest-comment .row2 { grid-template-columns:1fr; } }
        .card { background:var(--card); border-radius:10px; box-shadow:0 1px 2px rgba(0,0,0,.12); padding:16px; margin-bottom:16px; }
        .post-head { display:flex; gap:10px; align-items:center; margin-bottom:10px; }
        .avatar { width:40px; height:40px; border-radius:50%; background:var(--blue); color:#fff; display:flex; align-items:center; justify-content:center; font-weight:700; flex-shrink:0; }
        .avatar.sm { width:32px; height:32px; font-size:.85rem; background:#8a8d91; }
        .avatar.sm.owner { background:var(--blue); }
        img.avatar { object-fit:cover; background:var(--line); }
        .avatar.xs { width:24px; height:24px; display:inline-block; vertical-align:middle; margin-inline-end:6px; }
        .avatar.lg { width:96px; height:96px; font-size:2.2rem; }
        .avatar-edit { display:flex; gap:16px; align-items:flex-start; }
        .avatar-edit form { margin:0; }
        .avatar-edit > div { min-width:0; flex:1; }
        input[type=file] { max-width:100%; font-size:.85rem; }
        .profile-card { text-align:center; }
        .profile-card .avatar.lg { margin:0 auto 8px; }
        .profile-card h3 { margin:0 0 6px; }
        .profile-card .about { text-align:start; margin:8px 0 0; }
        .social { display:flex; flex-wrap:wrap; gap:8px; justify-content:center; margin-top:12px; }
        .social a { width:34px; height:34px; border-radius:50%; display:flex; align-items:center; justify-content:center; color:#fff; font-weight:700; font-size:.8rem; text-decoration:none; }
        .social a:hover { opacity:.85; text-decoration:none; }
        .s-facebook { background:#1877f2; } .s-x { background:#000; } .s-instagram { background:#d62976; } .s-linkedin { background:#0a66c2; }
        .s-youtube { background:#ff0000; } .s-tiktok { background:#111; } .s-github { background:#24292f; } .s-whatsapp { background:#25d366; }
        .s-telegram { background:#229ed9; } .s-snapchat { background:#fffc00; color:#000 !important; } .s-threads { background:#000; } .s-website { background:#65676b; font-size:.65rem !important; }
        .pinned-list .unpin { margin:2px 0 0; } .pinned-list .unpin button { color:#b3261e; font-size:.8rem; }
        .meta { color:var(--muted); font-size:.85rem; }
        .post-title { font-size:1.25rem; margin:6px 0 8px; }
        .post-body img, .media img { max-width:100%; border-radius:8px; }
        .media { display:grid; gap:6px; margin:10px 0; }
        .media.multi { grid-template-columns: 1fr 1fr; }
        .embed-open { margin:-4px 0 10px; }
        .embed { position:relative; width:100%; margin:10px 0; background:#000; border-radius:8px; overflow:hidden; }
        .embed.fixed { background:transparent; }
        .embed.vertical { max-width:360px; margin-inline:auto; }
        .embed iframe, .embed video { position:absolute; inset:0; width:100%; height:100%; border:0; }
        .linkcard { display:block; border:1px solid var(--line); border-radius:8px; padding:12px; margin:10px 0; background:#f7f8fa; word-break:break-all; }
        a.preview { display:block; border:1px solid var(--line); border-radius:8px; overflow:hidden; margin:10px 0; background:#f7f8fa; color:var(--text); }
        a.preview:hover { text-decoration:none; background:#eef0f3; }
        a.preview img { width:100%; max-height:320px; object-fit:cover; display:block; }
        a.preview .pv { padding:10px 12px; }
        a.preview .site { color:var(--muted); font-size:.75rem; text-transform:uppercase; }
        a.preview .pt { font-weight:700; margin:2px 0; }
        a.preview .pd { color:var(--muted); font-size:.9rem; }
        video.video { display:block; width:100%; height:auto; max-height:80vh; margin:10px 0; background:#000; border-radius:8px; }
        audio.audio { width:100%; margin:8px 0; }
        .audio-row { background:#f7f8fa; border:1px solid var(--line); border-radius:8px; padding:8px 12px; margin:8px 0; }
        .audio-row .meta { margin-bottom:2px; }
        .files { list-style:none; padding:0; margin:10px 0; }
        .files li a { display:flex; gap:10px; align-items:center; border:1px solid var(--line); border-radius:8px; padding:8px 12px; margin-bottom:6px; color:var(--text); }
        .files .ext { background:#b3261e; color:#fff; font-size:.7rem; font-weight:700; border-radius:4px; padding:2px 6px; text-transform:uppercase; }
        .media.n3 { grid-template-columns:1fr 1fr 1fr; }
        .media img { width:100%; height:100%; object-fit:cover; aspect-ratio:auto; }
        .media.multi img { aspect-ratio:1/1; }
        .article-body figure { margin:12px 0; }
        .article-body h2, .article-body h3 { margin:18px 0 8px; }
        .article-body blockquote { border-inline-start:4px solid var(--line); margin:10px 0; padding:2px 14px; color:#444; }
        .like-form { display:inline; }
        .like-form button { background:none; border:none; color:inherit; font:inherit; cursor:pointer; padding:0; }
        .like-form button.liked { color:var(--blue); font-weight:700; }
        .visually-hidden { position:absolute; width:1px; height:1px; overflow:hidden; clip:rect(0 0 0 0); white-space:nowrap; }
        .react-summary { display:inline-flex; align-items:center; gap:6px; color:inherit; }
        .react-icons { display:inline-flex; }
        .react-icons span { display:inline-grid; place-items:center; width:20px; height:20px; border-radius:50%; background:var(--card); box-shadow:0 0 0 2px var(--card); font-size:.85rem; line-height:1; }
        .react-icons span + span { margin-inline-start:-4px; }
        .react-wrap { position:relative; display:inline-block; }
        .like-form .react-main { -webkit-touch-callout:none; user-select:none; }
        .like-form .react-main.reacted { font-weight:700; color:#d89200; }
        .like-form .react-main.r-like { color:var(--blue); }
        .like-form .react-main.r-love { color:#e0245e; }
        .like-form .react-main.r-angry { color:#e4572e; }
        .react-picker { position:absolute; bottom:calc(100% + 8px); inset-inline-start:-10px; display:none; gap:2px; padding:5px 8px; background:var(--card); border-radius:999px; box-shadow:0 2px 14px rgba(0,0,0,.22); white-space:nowrap; z-index:15; }
        .react-picker::after { content:""; position:absolute; inset-inline:0; top:100%; height:12px; }
        .react-wrap:focus-within .react-picker, .react-wrap.open .react-picker { display:flex; }
        @media (hover:hover) { .react-wrap:hover .react-picker { display:flex; } }
        .like-form .react-picker button { font-size:1.7rem; line-height:1; padding:2px 3px; border-radius:50%; transition:transform .12s; }
        .like-form .react-picker button:hover, .like-form .react-picker button:focus-visible { transform:scale(1.3) translateY(-3px); }
        .like-form .react-picker button[aria-pressed=true] { background:var(--line); }
        .react-tabs { display:flex; flex-wrap:wrap; gap:6px; border-bottom:1px solid var(--line); padding-bottom:8px; margin-bottom:8px; }
        .react-tabs a { padding:4px 12px; border-radius:999px; color:var(--text); }
        .react-tabs a[aria-current] { background:#e7f0fd; color:var(--blue); font-weight:700; }
        .react-people { list-style:none; margin:0; padding:0; }
        .react-people li { display:flex; align-items:center; gap:10px; padding:8px 0; border-bottom:1px solid var(--line); }
        .react-badge { font-size:1.3rem; line-height:1; }
        .copy-row { display:flex; gap:8px; align-items:flex-start; margin-bottom:8px; }
        .copy-row > code, .copy-row > pre { flex:1; min-width:0; margin:0; }
        .setup pre { background:#f0f2f5; border-radius:6px; padding:8px 10px; white-space:pre-wrap; word-break:break-all; font-size:.8rem; }
        .setup summary { cursor:pointer; font-weight:600; margin:10px 0; }
        .api-key-form { display:flex; flex-wrap:wrap; gap:10px; align-items:flex-end; margin:8px 0 12px; }
        .api-key-form > div:first-child { flex:1; min-width:200px; }
        .api-keys td, .api-keys th { font-size:.9rem; }
        nav.account { display:flex; gap:12px; align-items:center; }
        nav.account form { margin:0; }
        .linkbtn { background:none; border:none; color:var(--blue); font:inherit; cursor:pointer; padding:0; }
        .tags a { display:inline-block; margin-inline-end:8px; font-size:.9rem; }
        .chip { display:inline-block; background:#e7f3ff; color:var(--blue); border-radius:12px; padding:1px 10px; font-size:.8rem; font-weight:600; }
        .stats { display:flex; flex-wrap:wrap; gap:6px 18px; border-top:1px solid var(--line); margin-top:12px; padding-top:8px; color:var(--muted); font-size:.9rem; }
        .comment { display:flex; gap:8px; margin-top:10px; }
        .bubble { background:var(--bg); border-radius:16px; padding:8px 12px; }
        .bubble .name { font-weight:600; font-size:.9rem; }
        .badge { font-size:.7rem; font-weight:700; border-radius:8px; padding:0 6px; margin-inline-start:4px; }
        .badge.owner { background:var(--blue); color:#fff; }
        .badge.verified { background:#e6f4ea; color:var(--green); }
        .replies { margin-inline-start:40px; }
        .side h3 { margin:0 0 8px; font-size:1rem; }
        .side ul { list-style:none; margin:0; padding:0; }
        .side li { padding:4px 0; }
        .connect code, .fedi-card code, code.block { display:block; background:var(--bg); padding:8px; border-radius:6px; word-break:break-all; font-size:.85rem; margin:6px 0; }
        .btn { display:inline-block; background:var(--blue); color:#fff; border:none; border-radius:6px; padding:9px 16px; font-weight:600; cursor:pointer; font-size:.95rem; }
        .btn.secondary { background:var(--line); color:var(--text); }
        .btn.small { padding:4px 10px; font-size:.8rem; }
        .play-badge { display:inline-flex; align-items:center; gap:8px; background:#000; color:#fff; border:1px solid #a6a6a6; border-radius:8px; padding:5px 14px 5px 10px; line-height:1.1; font-size:1.15rem; font-weight:600; }
        .play-badge:hover { text-decoration:none; background:#1a1a1a; }
        .play-badge small { display:block; font-size:.62rem; font-weight:400; text-transform:uppercase; letter-spacing:.02em; }
        .app-card { text-align:center; }
        .app-card-qr svg, .app-qr svg { display:block; margin:0 auto; background:#fff; border-radius:8px; max-width:100%; height:auto; }
        .app-card .meta { margin:6px 0 10px; }
        .app-qr-row { display:flex; flex-wrap:wrap; gap:24px; align-items:center; margin:16px 0; }
        .app-qr { margin:0; text-align:center; }
        .app-actions { display:flex; flex-direction:column; align-items:flex-start; gap:12px; flex:1; min-width:220px; }
        .get-ownbook h2 { font-size:1.1rem; margin:20px 0 6px; }
        .get-ownbook .steps li { margin-bottom:6px; }
        .get-buttons { display:flex; flex-wrap:wrap; gap:8px; }
        .link-danger { background:none; border:none; padding:0; color:#b3261e; cursor:pointer; font:inherit; }
        .link-danger:hover { text-decoration:underline; }
        .delete-form { margin:0; }
        .remove-files { margin:8px 0; } .remove-files form { margin:4px 0; display:flex; gap:8px; align-items:center; }
        label { display:block; font-weight:600; margin:10px 0 4px; }
        input[type=text], input[type=email], input[type=password], textarea { width:100%; padding:9px; border:1px solid #ccd0d5; border-radius:6px; font:inherit; }
        .check { font-weight:400; display:flex; gap:8px; align-items:center; }
        .alert { padding:10px 14px; border-radius:8px; margin-bottom:16px; }
        .alert.ok { background:#e6f4ea; color:var(--green); }
        .alert.err { background:#fdecea; color:#b3261e; }
        .pagination { display:flex; gap:10px; justify-content:center; align-items:center; }
        .feed-status { text-align:center; padding:10px 0 20px; min-height:1em; }
        footer { text-align:center; color:var(--muted); font-size:.85rem; padding:30px 0; }
        .footer-pages { display:flex; flex-wrap:wrap; justify-content:center; gap:6px 18px; margin:0 16px 12px; font-size:.95rem; }
        .lang-menu { display:inline-block; margin-inline-start:6px; position:relative; }
        .lang-menu summary { cursor:pointer; list-style:none; display:inline; }
        .lang-menu summary::-webkit-details-marker { display:none; }
        .lang-menu ul { position:absolute; bottom:1.8em; inset-inline-start:50%; transform:translateX(-50%); background:var(--card); box-shadow:0 2px 10px rgba(0,0,0,.18); border-radius:8px; list-style:none; margin:0; padding:6px 0; min-width:170px; text-align:start; z-index:20; }
        [dir=rtl] .lang-menu ul { transform:translateX(50%); }
        .lang-menu li a { display:block; padding:4px 14px; color:var(--text); }
        .lang-top summary, .lang-side summary { padding:5px 10px; border-radius:999px; background:var(--bg); white-space:nowrap; font-size:.9rem; }
        .lang-top summary:hover, .lang-side summary:hover { background:var(--line); }
        .lang-menu.lang-top { margin:0; }
        .lang-top ul { bottom:auto; top:calc(100% + 6px); inset-inline-start:auto; inset-inline-end:0; transform:none; }
        [dir=rtl] .lang-top ul { transform:none; }
        .lang-side { margin:0; }
        .lang-side summary > span[aria-hidden] { display:none; }
        .lang-side ul { bottom:auto; top:calc(100% + 6px); inset-inline-start:0; transform:none; }
        [dir=rtl] .lang-side ul { transform:none; }
        .side-links ul { list-style:none; margin:0; padding:0; }
        .side-links li { display:flex; align-items:center; gap:10px; padding:6px 0; border-bottom:1px solid var(--line); }
        .side-links li:last-child { border-bottom:none; }
        .side-links .ic { width:28px; height:28px; flex:0 0 28px; display:inline-grid; place-items:center; border-radius:50%; background:var(--bg); font-size:.95rem; }
        .side-links a, .side-links summary { color:var(--text); }
        .side-links .mcp-url { font-size:.8rem; color:var(--muted); word-break:break-all; }
        .get-site { text-align:center; }
        .fedi-form { margin-top:10px; }
        .fedi-row { display:flex; gap:6px; }
        .fedi-row input { flex:1; min-width:0; margin:0; }
        .source-link { margin:10px 0 0; font-size:.9rem; }
        .source-link a { color:var(--muted); }
        .source-link a:hover { color:var(--blue); }
        .get-site .btn { display:inline-block; margin-top:6px; text-decoration:none; }
        select { -webkit-appearance:none; appearance:none; width:100%; max-width:100%; padding:9px 12px; padding-inline-end:36px; border:1px solid #ccd0d5; border-radius:8px; background:var(--card) url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1.5l5 5 5-5' fill='none' stroke='%2365676b' stroke-width='1.8' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E") no-repeat right 12px center; color:var(--text); font:inherit; line-height:1.3; cursor:pointer; transition:border-color .15s, box-shadow .15s; }
        [dir=rtl] select { background-position:left 12px center; }
        select:hover { border-color:#a8adb3; }
        select:focus { outline:none; border-color:var(--blue); box-shadow:0 0 0 3px rgba(24,119,242,.18); }
        select::-ms-expand { display:none; }
        .api-key-form select, .inline-select { width:auto; min-width:150px; }
        .lang-menu li a[aria-current] { font-weight:700; color:var(--blue); }
        @if ($obFont === 'system')[dir=rtl] body { font-family: "Noto Sans Arabic", "Segoe UI", Tahoma, "Geeza Pro", system-ui, sans-serif; }@endif
        code, pre, input[type=email], input[type=url] { direction: ltr; unicode-bidi: isolate; }
        [dir=rtl] code.block, [dir=rtl] pre { text-align: left; }
        table { width:100%; border-collapse:collapse; }
        td, th { text-align:start; padding:6px; border-bottom:1px solid var(--line); vertical-align:top; }
        [dir=rtl] .replies { margin-inline-start:40px; }
    </style>
</head>
<body>
<header class="top">
    <div class="inner">
        <a class="brand" href="{{ route('home') }}"><img class="brand-icon" src="{{ $siteIcon['custom'] ? $siteIcon[192] : $siteIcon['svg'] }}" alt="" width="32" height="32">{{ $siteSettings['site_title'] }}</a>
        <nav class="menu">
            @foreach ($menuPages as $menuPage)
                <a href="{{ $menuPage->url() }}">{{ $menuPage->title }}</a>
            @endforeach
        </nav>
        <form class="search" action="{{ route('home') }}" method="get">
            <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Search posts') }}">
        </form>
        <nav class="account">
            @include('site._lang_menu', ['where' => 'top'])
            @auth
                @if (auth()->user()->is_owner)<a href="{{ route('dashboard') }}">{{ __('Dashboard') }}</a>@endif
                <a href="{{ route('account') }}" class="me">@if (auth()->user()->avatarUrl())<img class="avatar xs" src="{{ auth()->user()->avatarUrl() }}" alt="">@endif{{ auth()->user()->name }}</a>
                <form method="post" action="{{ route('logout') }}">@csrf<button class="linkbtn" type="submit">{{ __('Sign out') }}</button></form>
            @else
                <a href="{{ route('login') }}">{{ __('Sign in') }}</a>
                @if ($siteSettings['registration_enabled'])<a class="btn small" href="{{ route('register') }}">{{ __('Join') }}</a>@endif
            @endauth
        </nav>
    </div>
</header>

@yield('body')

<footer>
    @if ($footerPages->isNotEmpty())
        <nav class="footer-pages" aria-label="{{ __('Pages') }}">@foreach ($footerPages as $footerPage)<a href="{{ $footerPage->url() }}">{{ $footerPage->title }}</a>@endforeach</nav>
    @endif
    {{ $siteSettings['site_title'] }} · <a href="{{ route('feed') }}">RSS</a> · <a href="{{ route('reader-app') }}">{{ __('Get the app') }}</a> · <a href="{{ route('get-ownbook') }}">{{ __('Powered by Ownbook') }}</a> · {{ __('AI assistants:') }} <a href="{{ url('/mcp') }}" dir="ltr">{{ url('/mcp') }}</a>
    @include('site._lang_menu', ['where' => 'foot'])
</footer>
{{-- Interface text for the page's scripts, in the visitor's language. --}}
@auth<script src="{{ asset('js/reactions.js') }}?v={{ config('app.version') }}" defer></script>@endauth
<script>window.OB_T = @json(\App\Support\Locales::jsStrings());</script>
<script src="{{ asset('js/video.js') }}?v={{ config('app.version') }}" defer></script>
{{-- WebMCP: lets an AI assistant built into the browser use this site's tools (navigator.modelContext). --}}
@php($mcpManifest = ['name' => $siteSettings['site_title'], 'public_endpoint' => url('/mcp'), 'owner_endpoint' => url('/mcp/owner'), 'webmcp_owner_endpoint' => auth()->user()?->is_owner ? url('/webmcp/owner') : null, 'oauth_metadata' => url('/.well-known/oauth-protected-resource')])
<script type="application/json" id="mcp-manifest">{!! json_encode($mcpManifest, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
<script src="{{ asset('js/webmcp.js') }}?v={{ config('app.version') }}" defer></script>
@stack('scripts')

</body>
</html>
