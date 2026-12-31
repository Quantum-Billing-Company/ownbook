@extends('layouts.app', ['title' => __('Dashboard')])

@push('head')
<style>{!! \App\Support\Fonts::faceCss() !!} .font-preview { margin:8px 0 4px; padding:8px 10px; border:1px solid var(--line); border-radius:8px; font-size:.95rem; } .font-preview > div { padding:4px 0; border-bottom:1px solid var(--line); } .font-preview > div:last-child { border-bottom:none; } .font-preview [dir=rtl] { text-align:right; } .font-preview [dir=ltr] { text-align:left; }
.stats-totals { display:grid; grid-template-columns:repeat(3,1fr); gap:8px; margin:10px 0; }
.stats-totals > div { border:1px solid var(--line); border-radius:10px; padding:10px; text-align:center; }
.stats-totals strong { display:block; font-size:1.6rem; line-height:1.2; }
.stats-totals span { color:var(--muted); font-size:.85rem; }
.stats-chart { display:flex; align-items:flex-end; gap:2px; block-size:90px; margin-top:12px; padding:0 2px; border-bottom:1px solid var(--line); }
.stats-chart > span { flex:1; block-size:100%; display:flex; align-items:flex-end; min-inline-size:2px; }
.stats-chart > span:hover i { opacity:.7; }
.stats-chart i { display:block; inline-size:100%; background:var(--blue); border-radius:3px 3px 0 0; }
.stats-chart-axis { display:flex; justify-content:space-between; margin:2px 0 10px; font-size:.75rem; }
.stats-table-wrap { overflow-x:auto; }
.stats-table th, .stats-table td { padding:7px 6px; border-bottom:1px solid var(--line); text-align:end; vertical-align:top; white-space:nowrap; }
.stats-table th { color:var(--muted); font-size:.8rem; font-weight:600; }
.stats-table th:first-child, .stats-table td:first-child { text-align:start; white-space:normal; inline-size:100%; }
.stats-table .meta { font-size:.75rem; }</style>
@endpush

@section('body')
<div class="layout">
    <main>
        @if (session('status'))<div class="alert ok">{{ __(session('status')) }}</div>@endif
        @if ($errors->any())<div class="alert err">{{ __($errors->first()) }}</div>@endif

        @include('site._composer', ['categories' => $categories, 'uploadLimit' => $uploadLimit])

        @include('dashboard._stats')

        <div class="card" id="connect">
            <h2 style="margin-top:0">{{ __('Connect your AI assistant') }}</h2>
            <p>{{ __('Your assistant can post, create pages, reply and moderate for you through the owner connector. Give it this address, then let it in one of two ways.') }}</p>
            <label>{{ __('Owner connector URL') }}</label>
            <code class="block">{{ url('/mcp/owner') }}</code>

            <h3 id="api-keys">{{ __('1. API key (Claude, Claude Code, Cursor, scripts)') }}</h3>
            <p>{{ __('Make a key here and give it to your AI app. Anyone with the key has full control of your site, so keep it private and revoke it if it leaks.') }}</p>
            @php($newKey = session('api_key'))
            @if ($newKey)
                <div class="alert ok">{{ __('Copy this key now. It is shown only once.') }}</div>
                <div class="copy-row"><code class="block" id="new-api-key">{{ $newKey }}</code><button type="button" class="btn small secondary copy-btn" data-copy="#new-api-key">{{ __('Copy') }}</button></div>
            @endif
            <form method="post" action="{{ route('dashboard.api-keys') }}" class="api-key-form">
                @csrf
                <div><label for="api-key-name">{{ __('Name') }}</label><input id="api-key-name" name="name" maxlength="100" required placeholder="{{ __('For example: Claude Code on my laptop') }}"></div>
                <div><label for="api-key-expires">{{ __('Expires') }}</label>
                    <select id="api-key-expires" name="expires">
                        <option value="0">{{ __('Never') }}</option>
                        <option value="30">{{ __('In 30 days') }}</option>
                        <option value="90" selected>{{ __('In 90 days') }}</option>
                        <option value="365">{{ __('In 1 year') }}</option>
                    </select></div>
                <div><button class="btn small" type="submit">{{ __('Make an API key') }}</button></div>
            </form>
            @if ($apiKeys->isNotEmpty())
                <table class="api-keys">
                    <tr><th>{{ __('Name') }}</th><th>{{ __('Key') }}</th><th>{{ __('Last used') }}</th><th>{{ __('Expires') }}</th><th></th></tr>
                    @foreach ($apiKeys as $key)
                        <tr>
                            <td dir="auto">{{ $key->name }}</td>
                            <td><code>{{ $key->hint }}</code></td>
                            <td class="meta">{{ $key->last_used_at ? $key->last_used_at->diffForHumans() : __('Never used') }}</td>
                            <td class="meta">@if ($key->isExpired())<span style="color:#b3261e">{{ __('Expired') }}</span>@elseif ($key->expires_at){{ $key->expires_at->translatedFormat('j M Y') }}@else{{ __('Never') }}@endif</td>
                            <td><form method="post" action="{{ route('dashboard.api-keys.revoke', $key) }}" onsubmit="return confirm(@js(__('Revoke this API key? Apps using it stop working.')))">@csrf @method('DELETE')<button class="linkbtn link-danger">{{ __('Revoke') }}</button></form></td>
                        </tr>
                    @endforeach
                </table>
            @endif
            @php($keyText = $newKey ?: 'YOUR_API_KEY')
            <details class="setup">
                <summary>{{ __('How to add the key to your app') }}</summary>
                @unless ($newKey)<p class="meta">{{ __('Replace YOUR_API_KEY with your key.') }}</p>@endunless
                <p><strong>{{ __('Claude (website or desktop app)') }}</strong> · {{ __('Settings, Connectors, Add custom connector. Paste the owner connector URL, choose API key as the sign-in method, paste the key and keep Send as: Authorization: Bearer.') }}</p>
                <p><strong>Claude Code</strong> · {{ __('run in a terminal:') }}</p>
                <div class="copy-row"><pre id="setup-claude-code">claude mcp add --transport http ownbook {{ url('/mcp/owner') }} --header "Authorization: Bearer {{ $keyText }}"</pre><button type="button" class="btn small secondary copy-btn" data-copy="#setup-claude-code">{{ __('Copy') }}</button></div>
                <p><strong>Cursor, Windsurf {{ __('and other MCP apps') }}</strong> · {{ __('add to the app\'s MCP settings file (mcp.json):') }}</p>
                <div class="copy-row"><pre id="setup-json">{!! e(json_encode(['mcpServers' => ['ownbook' => ['url' => url('/mcp/owner'), 'headers' => ['Authorization' => 'Bearer '.$keyText]]]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) !!}</pre><button type="button" class="btn small secondary copy-btn" data-copy="#setup-json">{{ __('Copy') }}</button></div>
                <p><strong>VS Code</strong> · {{ __('add to .vscode/mcp.json:') }}</p>
                <div class="copy-row"><pre id="setup-vscode">{!! e(json_encode(['servers' => ['ownbook' => ['type' => 'http', 'url' => url('/mcp/owner'), 'headers' => ['Authorization' => 'Bearer '.$keyText]]]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) !!}</pre><button type="button" class="btn small secondary copy-btn" data-copy="#setup-vscode">{{ __('Copy') }}</button></div>
                <p><strong>{{ __('Any other app or script') }}</strong> · {{ __('send this header with every request to the owner connector URL:') }}</p>
                <div class="copy-row"><pre id="setup-header">Authorization: Bearer {{ $keyText }}</pre><button type="button" class="btn small secondary copy-btn" data-copy="#setup-header">{{ __('Copy') }}</button></div>
                <p class="meta">{{ __('Test it with curl:') }}</p>
                <div class="copy-row"><pre id="setup-curl">curl {{ url('/mcp/owner') }} -H "Authorization: Bearer {{ $keyText }}" -H "Content-Type: application/json" -H "Accept: application/json, text/event-stream" -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}'</pre><button type="button" class="btn small secondary copy-btn" data-copy="#setup-curl">{{ __('Copy') }}</button></div>
            </details>


            <h3>{{ __('2. Sign in instead (Claude, ChatGPT)') }}</h3>
            <p>{{ __('Use this for Claude (website, desktop and phone apps) and ChatGPT. Add a custom connector with the address above. The app opens this site, you sign in with your email, password and the code from your phone, and it is connected. You can remove it any time under Connected apps.') }}</p>
            <ul class="meta" style="margin-top:0">
                <li>{{ __('Claude: Settings, Connectors, Add custom connector, then paste the address.') }}</li>
                <li>{{ __('ChatGPT: add a custom connector (app) with the address and choose OAuth sign-in.') }}</li>
            </ul>

            <h3>{{ __('For visitors') }}</h3>
            <label>{{ __('Public connector URL (for visitors)') }}</label>
            <code class="block">{{ url('/mcp') }}</code>
            <p class="meta">{{ __('Sorting new posts into categories and hashtags runs from your assistant on a schedule you set there, using the tools list_uncategorized_posts and categorize_post.') }}</p>
            <p class="meta">{{ __('Assistants that run inside the browser (WebMCP) find the same tools on every page of this site. While you are signed in here, they also get your owner tools, through :url.', ['url' => url('/webmcp/owner')]) }}</p>
            <script>
            document.addEventListener('click', function (e) {
                var b = e.target.closest('.copy-btn');
                if (!b || !navigator.clipboard) return;
                var el = document.querySelector(b.getAttribute('data-copy'));
                if (!el) return;
                navigator.clipboard.writeText(el.textContent.trim()).then(function () {
                    var t = b.textContent; b.textContent = @js(__('Copied')); setTimeout(function () { b.textContent = t; }, 1500);
                });
            });
            </script>
        </div>

        <div class="card">
            <h2 style="margin-top:0">{{ __('Ownbook Post Copier (browser extension)') }}</h2>
            <p>{{ __('The extension reads your own profile on Facebook, X, Instagram or Threads in Chrome and copies the posts you wrote, with their text, pictures and dates, to this site. It can also check every so often for new posts while Chrome is open.') }}</p>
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

        <div class="card" id="reader-list">
            <h2 style="margin-top:0">{{ __('Ownbook Reader list') }}</h2>
            @if (session('directory_error'))<div class="alert err">{{ __(session('directory_error')) }}</div>@endif
            @if ($directory['hub'])
                <p>{{ __('Other Ownbook sites can ask to be listed in the Ownbook Reader app. This site receives their requests. Each one is checked (the request comes from the site itself and it has an Ownbook feed). A GitHub Action in ownbook-feed reads this list every few hours and opens a pull request for each site; a site is listed only when you merge it, and closing the pull request turns it down.') }}</p>
                @forelse ($directory['requests'] as $r)
                    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;padding:6px 0;border-bottom:1px solid var(--line);flex-wrap:wrap">
                        <div dir="auto"><span class="badge {{ $r->action === 'leave' ? 'pinned' : 'verified' }}">{{ $r->action === 'leave' ? __('Leave') : __('Join') }}</span>
                            <strong>{{ $r->title }}</strong>
                            <span class="meta"><a href="{{ $r->site_url }}" dir="ltr" rel="nofollow noopener" target="_blank">{{ $r->site_url }}</a> · {{ $r->updated_at->diffForHumans() }}</span></div>
                        <form method="post" action="{{ route('directory.forget', $r) }}">@csrf @method('DELETE')<button class="btn small secondary">{{ __('Remove') }}</button></form>
                    </div>
                @empty
                    <p class="meta">{{ __('No requests yet.') }}</p>
                @endforelse
            @else
                <p>{{ __('The Ownbook Reader app shows new users a list of Ownbook sites to follow. You can ask to have your site in it. Your site\'s address, title and description are sent to the Ownbook directory (:hub). Each site is checked by hand before it is listed, and you can ask to leave at any time.', ['hub' => parse_url($directory['hubUrl'], PHP_URL_HOST)]) }}</p>
                <p class="meta">
                    @if ($directory['listed'] === true){{ __('Your site is in the list.') }}
                    @elseif ($settings['directory_status'] === 'asked_join'){{ __('You asked to join :when. The request is waiting for review.', ['when' => $directory['askedAt']?->diffForHumans()]) }}
                    @elseif ($settings['directory_status'] === 'asked_leave'){{ __('You asked to leave :when.', ['when' => $directory['askedAt']?->diffForHumans()]) }}
                    @elseif (str_starts_with($settings['directory_status'], 'failed_')){{ __('The last request could not be sent:') }} {{ \App\Support\Directory::text($settings['directory_error']) }}
                    @else{{ __('Your site is not in the list.') }}@endif
                </p>
                <form method="post" action="{{ route('directory.ask') }}">@csrf
                    @if ($directory['listed'] === true)
                        <button class="btn small secondary" name="action" value="leave" onclick="return confirm(@js(__('Ask to take your site off the Ownbook Reader list?')))">{{ __('Ask to leave the list') }}</button>
                    @else
                        <button class="btn small" name="action" value="join">{{ __('Ask to join the list') }}</button>
                    @endif
                </form>
            @endif
        </div>

        @include('dashboard._fediverse')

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
                @if ($aboutPage?->isHtml())
                    <p>{{ __('About you') }}: <a href="{{ route('pages.edit', $aboutPage) }}">{{ __('Edit page') }}</a></p>
                @else
                <label for="about">{{ __('About you') }}</label>
                <textarea id="about" name="about" rows="4" dir="auto" placeholder="{{ __('A few lines about yourself. Markdown works.') }}">{{ old('about', $aboutPage?->body) }}</textarea>
                @endif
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
        <div class="card" id="pages">
            <h3>{{ __('Pages') }} @if ($pageCount)<span class="meta">({{ $pageCount }})</span>@endif</h3>
            <p class="meta">{{ __('Make pages such as About us, Jobs or Privacy policy, and choose where their links show: header, sidebar or footer.') }}</p>
            <a class="btn small" href="{{ route('pages') }}">{{ __('Manage pages') }}</a>
        </div>
        <div class="card" id="sidebar-order">
            <h3>{{ __('Sidebar order') }}</h3>
            <p class="meta">{{ __('Move the sections of your sidebar up or down. The first one is at the top. Empty sections stay hidden.') }}</p>
            @foreach (\App\Models\Setting::sidebarOrder() as $section)
                <div class="pin-row">
                    <span class="pin-n">{{ $loop->iteration }}</span>
                    <span style="flex:1;min-width:0">{{ __(\App\Models\Setting::SIDEBAR[$section]) }}</span>
                    <form method="post" action="{{ route('dashboard.sidebar') }}">@csrf
                        <input type="hidden" name="section" value="{{ $section }}">
                        @unless ($loop->first)<button class="linkbtn" name="action" value="up" title="{{ __('Move up') }}" aria-label="{{ __('Move up') }}: {{ __(\App\Models\Setting::SIDEBAR[$section]) }}">↑</button>@endunless
                        @unless ($loop->last)<button class="linkbtn" name="action" value="down" title="{{ __('Move down') }}" aria-label="{{ __('Move down') }}: {{ __(\App\Models\Setting::SIDEBAR[$section]) }}">↓</button>@endunless
                    </form>
                </div>
            @endforeach
            @if ($settings['sidebar_order'] !== '')
                <form method="post" action="{{ route('dashboard.sidebar') }}" style="margin-top:8px">@csrf<button class="linkbtn" name="action" value="reset">{{ __('Back to the default order') }}</button></form>
            @endif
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
                <p class="meta" style="margin:4px 0 0">{{ __('Visitors see this language unless they pick another one from the language menu.') }}</p>
                <label for="text_direction">{{ __('Text direction') }}</label>
                <select id="text_direction" name="text_direction">
                    <option value="auto" @selected($settings['text_direction'] === 'auto')>{{ __('Follow the language') }}</option>
                    <option value="rtl" @selected($settings['text_direction'] === 'rtl')>{{ __('Right to left') }}</option>
                    <option value="ltr" @selected($settings['text_direction'] === 'ltr')>{{ __('Left to right') }}</option>
                </select>
                <h4 class="set-group">{{ __('Look') }}</h4>
                @php($curFont = \App\Support\Fonts::current($settings['site_font'] ?? null))
                <label for="site_font">{{ __('Font') }}</label>
                <select id="site_font" name="site_font">
                    @foreach (\App\Support\Fonts::ALL as $key => [$fontName, $family])
                        <option value="{{ $key }}" @selected($curFont === $key)>{{ $family ? $fontName : __($fontName) }}</option>
                    @endforeach
                </select>
                <div class="font-preview">
                    @foreach (\App\Support\Fonts::ALL as $key => [$fontName, $family])
                        <div style="font-family:{{ \App\Support\Fonts::stack($key) }}"><div class="meta">{{ $family ? $fontName : __($fontName) }}</div><div dir="rtl" lang="ar">مرحبًا بك في موقعي</div><div dir="ltr" lang="en">Hello from my site</div></div>
                    @endforeach
                </div>
                <label for="font_size">{{ __('Text size') }}</label>
                <select id="font_size" name="font_size" class="inline-select">
                    @foreach (\App\Support\Fonts::SIZES as $px)
                        <option value="{{ $px }}" @selected(\App\Support\Fonts::size($settings['font_size'] ?? 16) === $px)>{{ $px === 16 ? __(':size px (normal)', ['size' => $px]) : __(':size px', ['size' => $px]) }}</option>
                    @endforeach
                </select>
                <label for="line_height">{{ __('Line height') }}</label>
                <select id="line_height" name="line_height" class="inline-select">
                    @foreach (\App\Support\Fonts::LINE_HEIGHTS as $lh)
                        <option value="{{ $lh }}" @selected(\App\Support\Fonts::lineHeight($settings['line_height'] ?? '1.5') === $lh)>{{ $lh === '1.5' ? __(':value (normal)', ['value' => $lh]) : $lh }}</option>
                    @endforeach
                </select>
                <label class="check"><input type="checkbox" name="show_source_link" value="1" @checked($settings['show_source_link'] ?? true)> {{ __('Show a link to the original post (for example on Facebook)') }}</label>
                <label class="check"><input type="checkbox" name="show_get_site_box" value="1" @checked($settings['show_get_site_box'] ?? true)> {{ __('Show “Want a site like this?” in the sidebar') }}</label>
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
