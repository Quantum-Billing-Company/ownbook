@extends('layouts.app', ['title' => __('Dashboard')])

@section('body')
<div class="layout">
    <main>
        @if (session('status'))<div class="alert ok">{{ __(session('status')) }}</div>@endif
        @if ($errors->any())<div class="alert err">{{ __($errors->first()) }}</div>@endif

        @include('site._composer', ['categories' => $categories, 'uploadLimit' => $uploadLimit])

        <div class="card">
            <h2 style="margin-top:0">{{ __('Connect your AI assistant') }}</h2>
            <p>{{ __('Add this as a custom connector in Claude, ChatGPT or another MCP client. It asks you to sign in once, then your assistant can post, create pages, reply and moderate for you.') }}</p>
            <label>{{ __('Owner connector URL') }}</label>
            <code class="block">{{ url('/mcp/owner') }}</code>
            <label>{{ __('Public connector URL (for visitors)') }}</label>
            <code class="block">{{ url('/mcp') }}</code>
            <p class="meta">{{ __('Sorting new posts into categories and hashtags runs from your assistant on a schedule you set there, using the tools list_uncategorized_posts and categorize_post.') }}</p>
            <p class="meta">{{ __('Assistants that run inside the browser (WebMCP) find the same tools on every page of this site. While you are signed in here, they also get your owner tools, through :url.', ['url' => url('/webmcp/owner')]) }}</p>
        </div>

        <div class="card">
            <h2 style="margin-top:0">{{ __('Facebook browser extension') }}</h2>
            <p>{{ __('The extension reads your own Facebook profile in Chrome and copies the posts you wrote, with their text and pictures, to this site. It can also check every so often for new posts while Chrome is open.') }}</p>
            @if (session('import_token'))
                <div class="alert ok">{{ __('Copy this key into the extension now. It is shown only once.') }}</div>
                <code class="block" dir="ltr">{{ session('import_token') }}</code>
            @endif
            <p class="meta">{{ __('Site address for the extension:') }} <code dir="ltr">{{ url('/') }}</code>
                @if ($hasImportToken) · {{ __('Key in use:') }} <code dir="ltr">{{ $importTokenHint }}</code>@else · {{ __('No key yet') }} @endif</p>
            <div style="display:flex;gap:6px;flex-wrap:wrap">
                <form method="post" action="{{ route('dashboard.import-token') }}">@csrf<button class="btn small">{{ $hasImportToken ? __('Make a new key') : __('Make a key') }}</button></form>
                @if ($hasImportToken)
                <form method="post" action="{{ route('dashboard.import-token') }}">@csrf @method('DELETE')<button class="btn small secondary">{{ __('Turn off the key') }}</button></form>
                @endif
            </div>
            <p class="meta">{{ __('To install: download ownbook-extension-:version.zip from the Ownbook releases page and unzip it, open chrome://extensions, turn on Developer mode, press Load unpacked and pick the unzipped folder. Then open the extension and enter the site address and the key.', ['version' => config('app.version')]) }}</p>
        </div>

        <div class="card" id="drafts">
            <h2 style="margin-top:0">{{ __('Drafts and scheduled posts') }} @if ($drafts->isNotEmpty())<span class="count">{{ $drafts->count() }}</span>@endif</h2>
            @forelse ($drafts as $d)
                <div class="draft-row" dir="auto">
                    <div class="draft-main">
                        <a href="{{ $d->url() }}"><strong>{{ \Illuminate\Support\Str::limit($d->title ?: ($d->excerpt(80) ?: '('.$d->type.')'), 80) }}</strong></a>
                        <div class="meta">
                            @if ($d->isScheduled())<span class="badge pinned">{{ __('Scheduled') }}</span> {{ __('publishes :when', ['when' => $d->published_at->diffForHumans()]) }}
                            @else<span class="badge verified">{{ __('Draft') }}</span> {{ __('saved :when', ['when' => $d->updated_at->diffForHumans()]) }}@endif
                        </div>
                    </div>
                    <form method="post" action="{{ route('post.publish', $d) }}">@csrf<button class="btn small" name="action" value="publish">{{ $d->isScheduled() ? __('Publish now') : __('Publish') }}</button></form>
                    <form method="post" action="{{ route('post.delete', $d) }}" onsubmit="return confirm(@js(__('Delete this draft? This cannot be undone.')))">@csrf @method('DELETE')<button class="btn small secondary">{{ __('Delete') }}</button></form>
                </div>
            @empty
                <p class="meta">{{ __('No drafts. Tick "Save as a draft" under "Category, hashtags and more" when you post, or use "Move to drafts" under a post.') }}</p>
            @endforelse
        </div>

        <div class="card">
            <h2 style="margin-top:0">{{ __('Members') }}</h2>
            @forelse ($members as $m)
                <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;padding:6px 0;border-bottom:1px solid var(--line);flex-wrap:wrap">
                    <div dir="auto"><strong>{{ $m->name }}</strong>
                        <span class="meta">{{ $m->email }} · {{ __('joined :when', ['when' => $m->created_at->diffForHumans()]) }}
                        · {{ $m->email_verified_at ? ($m->hasTwoFactor() ? __('two-factor on') : __('two-factor not set up')) : __('email not confirmed') }}
                        @if ($m->is_blocked) · <strong>{{ __('blocked') }}</strong>@endif</span></div>
                    <form method="post" action="{{ route('dashboard.member', $m) }}" style="display:flex;gap:4px">
                        @csrf
                        @if ($m->is_blocked)
                            <button class="btn small secondary" name="action" value="unblock">{{ __('Unblock') }}</button>
                        @else
                            <button class="btn small secondary" name="action" value="block">{{ __('Block') }}</button>
                        @endif
                        @if ($m->hasTwoFactor())<button class="btn small secondary" name="action" value="reset_two_factor">{{ __('Reset two-factor') }}</button>@endif
                        <button class="btn small secondary" name="action" value="delete" onclick="return confirm(@js(__('Delete this member account? Their comments stay.')))">{{ __('Delete') }}</button>
                    </form>
                </div>
            @empty
                <p class="meta">{{ __('No members yet.') }}@if ($settings['registration_enabled']) {{ __('People can join at:') }} <a href="{{ route('register') }}" dir="ltr">{{ route('register') }}</a>@endif</p>
            @endforelse
        </div>

        <div class="card">
            <h2 style="margin-top:0">{{ __('Comments waiting for approval') }}</h2>
            @forelse ($pending as $c)
                <div style="border-bottom:1px solid var(--line);padding:8px 0" dir="auto">
                    <div><strong>{{ $c->author_name }}</strong>
                        <span class="meta">{{ __('on') }} <a href="{{ $c->post->url() }}">{{ $c->post->title ?: $c->post->excerpt(50) }}</a> · {{ $c->created_at->diffForHumans() }}
                        @if ($c->visitor?->email) · {{ $c->visitor->email }} @endif
                        @if ($c->visitor?->phone) · {{ $c->visitor->phone }} @endif
                        @if ($c->client_name) · {{ __('via :app', ['app' => $c->client_name === 'website' ? __('website') : $c->client_name]) }} @endif</span></div>
                    <div style="white-space:pre-line">{{ $c->body }}</div>
                    <form method="post" action="{{ route('dashboard.moderate', $c) }}" style="display:flex;gap:6px;margin-top:6px">
                        @csrf
                        <button class="btn small" name="action" value="approve">{{ __('Approve') }}</button>
                        <button class="btn small secondary" name="action" value="reject">{{ __('Reject') }}</button>
                        <button class="btn small secondary" name="action" value="spam">{{ __('Spam') }}</button>
                        <button class="btn small secondary" name="action" value="delete" onclick="return confirm(@js(__('Delete this comment?')))">{{ __('Delete') }}</button>
                    </form>
                </div>
            @empty
                <p class="meta">{{ __('Nothing waiting.') }}</p>
            @endforelse
        </div>

        <div class="card">
            <h2 style="margin-top:0">{{ __('Connected apps') }}</h2>
            @forelse ($apps as $app)
                <div style="display:flex;justify-content:space-between;align-items:center;padding:6px 0">
                    <div><strong>{{ $app['client']->name }}</strong> <span class="meta">{{ __('signed in :when', ['when' => $app['last']?->diffForHumans()]) }}</span></div>
                    <form method="post" action="{{ route('dashboard.revoke', $app['client']->getKey()) }}">@csrf<button class="btn small secondary">{{ __('Remove access') }}</button></form>
                </div>
            @empty
                <p class="meta">{{ __('No assistant is connected yet.') }}</p>
            @endforelse
        </div>
    </main>

    <aside class="side">
        <div class="card">
            <h3>{{ __('Site') }}</h3>
            <table>@foreach ($stats as $label => $value)<tr><td>{{ __($label) }}</td><td><strong>{{ $value }}</strong></td></tr>@endforeach</table>
        </div>
        <div class="card">
            <h3>{{ __('Site icon') }}</h3>
            <div class="avatar-edit">
                <img src="{{ \App\Models\Setting::siteIcon()['custom'] ? \App\Models\Setting::siteIcon()[192] : asset('favicon.svg') }}" alt="" width="56" height="56" style="border-radius:12px;flex-shrink:0">
                <div>
                    <p class="meta" style="margin-top:0">{{ __("Shown in the browser tab, on phones' home screens and next to the site name. A square picture works best.") }}</p>
                    <form method="post" action="{{ route('dashboard.site-icon') }}" enctype="multipart/form-data">
                        @csrf
                        <input type="file" name="icon" accept="image/png,image/jpeg,image/webp,image/gif" required>
                        <p><button class="btn small" type="submit">{{ __('Upload icon') }}</button></p>
                    </form>
                    @if (\App\Models\Setting::siteIcon()['custom'])
                        <form method="post" action="{{ route('dashboard.site-icon') }}">@csrf<input type="hidden" name="remove" value="1"><button type="submit" class="link-danger">{{ __('Use the default icon') }}</button></form>
                    @endif
                </div>
            </div>
        </div>
        <div class="card">
            <h3>{{ __('Your profile in the sidebar') }}</h3>
            <p class="meta">{{ __('Your picture and name come from your account. The About text and the links show only when filled in.') }} <a href="{{ route('account') }}">{{ __('Your account') }}</a></p>
            <form method="post" action="{{ route('dashboard.profile') }}">
                @csrf
                <label for="about">{{ __('About you') }}</label>
                <textarea id="about" name="about" rows="4" dir="auto" placeholder="{{ __('A few lines about yourself. Markdown works.') }}">{{ old('about', $aboutText) }}</textarea>
                <details @if ($social || $errors->has('social')) open @endif><summary class="meta" style="cursor:pointer">{{ __('Social links') }}</summary>
                    @foreach (\App\Models\Setting::SOCIAL as $key => $label)
                        <label for="social-{{ $key }}">{{ __($label) }}</label>
                        <input type="text" id="social-{{ $key }}" name="social[{{ $key }}]" value="{{ old('social.'.$key, $social[$key] ?? '') }}" placeholder="{{ $key === 'whatsapp' ? __('Phone number or link') : 'https://' }}" dir="ltr">
                    @endforeach
                </details>
                <p><button class="btn" type="submit">{{ __('Save profile') }}</button></p>
            </form>
        </div>
        <div class="card">
            <h3>{{ __('Pinned posts') }}</h3>
            @forelse ($pinned as $p)
                <div class="pin-row">
                    <span class="pin-n">{{ $p->pinned_order }}</span>
                    <a href="{{ $p->url() }}" dir="auto">{{ \Illuminate\Support\Str::limit($p->title ?: $p->excerpt(60), 50) }}</a>
                    <form method="post" action="{{ route('post.pin', $p) }}">@csrf
                        @unless ($loop->first)<button class="linkbtn" name="action" value="up" title="{{ __('Move up') }}">↑</button>@endunless
                        @unless ($loop->last)<button class="linkbtn" name="action" value="down" title="{{ __('Move down') }}">↓</button>@endunless
                        <button class="linkbtn" name="action" value="unpin" title="{{ __('Unpin') }}">{{ __('Unpin') }}</button>
                    </form>
                </div>
            @empty
                <p class="meta">{{ __('None yet. Use Pin under a post to show it at the top of the sidebar.') }}</p>
            @endforelse
        </div>
        <div class="card">
            <h3>{{ __('Settings') }}</h3>
            <form method="post" action="{{ route('dashboard.settings') }}">
                @csrf
                <label>{{ __('Site title') }}</label>
                <input type="text" name="site_title" value="{{ $settings['site_title'] }}" required dir="auto">
                <label>{{ __('Description') }}</label>
                <textarea name="site_description" rows="3" dir="auto">{{ $settings['site_description'] }}</textarea>
                <h4 class="set-group">{{ __('Language') }}</h4>
                <label for="site_locale">{{ __('Site language') }}</label>
                <select id="site_locale" name="site_locale">
                    @foreach (\App\Support\Locales::ALL as $code => $lang)
                        <option value="{{ $code }}" @selected($settings['site_locale'] === $code)>{{ $lang[1] }}@if ($lang[1] !== $lang[0]) ({{ $lang[0] }})@endif</option>
                    @endforeach
                </select>
                <p class="meta" style="margin:4px 0 0">{{ __('Visitors see this language unless they pick another one at the bottom of the page.') }}</p>
                <label for="text_direction">{{ __('Text direction') }}</label>
                <select id="text_direction" name="text_direction">
                    <option value="auto" @selected($settings['text_direction'] === 'auto')>{{ __('Follow the language') }}</option>
                    <option value="rtl" @selected($settings['text_direction'] === 'rtl')>{{ __('Right to left') }}</option>
                    <option value="ltr" @selected($settings['text_direction'] === 'ltr')>{{ __('Left to right') }}</option>
                </select>
                <h4 class="set-group">{{ __('Comments') }}</h4>
                <label class="check"><input type="checkbox" name="comments_enabled" value="1" @checked($settings['comments_enabled'])> {{ __('Allow comments') }}</label>
                <label class="check"><input type="checkbox" name="allow_anonymous_comments" value="1" @checked(! $settings['require_email_for_comments'])> {{ __('Allow anonymous comments (no account or email needed)') }}</label>
                <label class="check"><input type="checkbox" name="moderate_unverified" value="1" @checked($settings['moderate_unverified'])> {{ __('Hold comments without a confirmed email for my approval') }}</label>
                <label class="check"><input type="checkbox" name="moderate_all" value="1" @checked($settings['moderate_all'])> {{ __('Hold every comment for my approval') }}</label>
                <h4 class="set-group">{{ __('People') }}</h4>
                <label class="check"><input type="checkbox" name="registration_enabled" value="1" @checked($settings['registration_enabled'])> {{ __('Let people join with their name and email (they confirm by an email link)') }}</label>
                <label class="check"><input type="checkbox" name="likes_enabled" value="1" @checked($settings['likes_enabled'])> {{ __('Allow reactions') }}</label>
                <p><button class="btn" type="submit">{{ __('Save') }}</button></p>
            </form>
        </div>
        <div class="card">
            <h3>{{ __('Your account') }}</h3>
            <p class="meta">{{ auth()->user()->hasTwoFactor() ? __('Two-factor sign-in: on') : __('Two-factor sign-in: off') }} · {{ trans_choice(':count recovery code left|:count recovery codes left', count(auth()->user()->two_factor_recovery_codes ?? [])) }}</p>
            <p class="meta">{{ __('Your name:') }} <strong>{{ auth()->user()->name }}</strong></p>
            <p><a class="btn small secondary" href="{{ route('account') }}">{{ __('Change name, recovery codes') }}</a></p>
        </div>
        <div class="card">
            <h3>Ownbook {{ config('app.version') }}</h3>
            <p><a class="btn small secondary" href="{{ route('updates') }}">{{ __('Updates') }}</a></p>
        </div>
    </aside>
</div>
@endsection
