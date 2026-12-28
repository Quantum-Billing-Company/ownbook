@extends('layouts.app', ['title' => 'Dashboard'])

@section('body')
<div class="layout">
    <main>
        @if (session('status'))<div class="alert ok">{{ session('status') }}</div>@endif
        @if ($errors->any())<div class="alert err">{{ $errors->first() }}</div>@endif

        @include('site._composer', ['categories' => $categories, 'uploadLimit' => $uploadLimit])

        <div class="card">
            <h2 style="margin-top:0">Connect your AI assistant</h2>
            <p>Add this as a custom connector in Claude, ChatGPT or another MCP client. It asks you to sign in once, then your assistant can post, create pages, reply and moderate for you.</p>
            <label>Owner connector URL</label>
            <code class="block">{{ url('/mcp/owner') }}</code>
            <label>Public connector URL (for visitors)</label>
            <code class="block">{{ url('/mcp') }}</code>
            <p class="meta">Sorting new posts into categories and hashtags runs from your assistant on a schedule you set there, using the tools list_uncategorized_posts and categorize_post.</p>
            <p class="meta">Assistants that run inside the browser (WebMCP) find the same tools on every page of this site. While you are signed in here, they also get your owner tools, through {{ url('/webmcp/owner') }}.</p>
        </div>

        <div class="card">
            <h2 style="margin-top:0">Facebook browser extension</h2>
            <p>The extension reads your own Facebook profile in Chrome and copies the posts you wrote, with their text and pictures, to this site. It can also check every so often for new posts while Chrome is open.</p>
            @if (session('import_token'))
                <div class="alert ok">Copy this key into the extension now. It is shown only once.</div>
                <code class="block" dir="ltr">{{ session('import_token') }}</code>
            @endif
            <p class="meta">Site address for the extension: <code dir="ltr">{{ url('/') }}</code>
                @if ($hasImportToken) · Key in use: <code dir="ltr">{{ $importTokenHint }}</code>@else · No key yet @endif</p>
            <div style="display:flex;gap:6px;flex-wrap:wrap">
                <form method="post" action="{{ route('dashboard.import-token') }}">@csrf<button class="btn small">{{ $hasImportToken ? 'Make a new key' : 'Make a key' }}</button></form>
                @if ($hasImportToken)
                <form method="post" action="{{ route('dashboard.import-token') }}">@csrf @method('DELETE')<button class="btn small secondary">Turn off the key</button></form>
                @endif
            </div>
            <p class="meta">To install: download ownbook-extension-{{ config('app.version') }}.zip from the Ownbook releases page and unzip it, open chrome://extensions, turn on Developer mode, press Load unpacked and pick the unzipped folder. Then open the extension and enter the site address and the key.</p>
        </div>

        <div class="card" id="drafts">
            <h2 style="margin-top:0">Drafts and scheduled posts @if ($drafts->isNotEmpty())<span class="count">{{ $drafts->count() }}</span>@endif</h2>
            @forelse ($drafts as $d)
                <div class="draft-row" dir="auto">
                    <div class="draft-main">
                        <a href="{{ $d->url() }}"><strong>{{ \Illuminate\Support\Str::limit($d->title ?: ($d->excerpt(80) ?: '('.$d->type.')'), 80) }}</strong></a>
                        <div class="meta">
                            @if ($d->isScheduled())<span class="badge pinned">Scheduled</span> publishes {{ $d->published_at->diffForHumans() }}
                            @else<span class="badge verified">Draft</span> saved {{ $d->updated_at->diffForHumans() }}@endif
                        </div>
                    </div>
                    <form method="post" action="{{ route('post.publish', $d) }}">@csrf<button class="btn small" name="action" value="publish">{{ $d->isScheduled() ? 'Publish now' : 'Publish' }}</button></form>
                    <form method="post" action="{{ route('post.delete', $d) }}" onsubmit="return confirm('Delete this draft? This cannot be undone.')">@csrf @method('DELETE')<button class="btn small secondary">Delete</button></form>
                </div>
            @empty
                <p class="meta">No drafts. Tick "Save as a draft" under "Category, hashtags and more" when you post, or use "Move to drafts" under a post.</p>
            @endforelse
        </div>

        <div class="card">
            <h2 style="margin-top:0">Members</h2>
            @forelse ($members as $m)
                <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;padding:6px 0;border-bottom:1px solid var(--line);flex-wrap:wrap">
                    <div dir="auto"><strong>{{ $m->name }}</strong>
                        <span class="meta">{{ $m->email }} · joined {{ $m->created_at->diffForHumans() }}
                        · {{ $m->email_verified_at ? ($m->hasTwoFactor() ? 'two-factor on' : 'two-factor not set up') : 'email not confirmed' }}
                        @if ($m->is_blocked) · <strong>blocked</strong>@endif</span></div>
                    <form method="post" action="{{ route('dashboard.member', $m) }}" style="display:flex;gap:4px">
                        @csrf
                        @if ($m->is_blocked)
                            <button class="btn small secondary" name="action" value="unblock">Unblock</button>
                        @else
                            <button class="btn small secondary" name="action" value="block">Block</button>
                        @endif
                        @if ($m->hasTwoFactor())<button class="btn small secondary" name="action" value="reset_two_factor">Reset two-factor</button>@endif
                        <button class="btn small secondary" name="action" value="delete" onclick="return confirm('Delete this member account? Their comments stay.')">Delete</button>
                    </form>
                </div>
            @empty
                <p class="meta">No members yet.@if ($settings['registration_enabled']) People can join at <a href="{{ route('register') }}">{{ route('register') }}</a>.@endif</p>
            @endforelse
        </div>

        <div class="card">
            <h2 style="margin-top:0">Comments waiting for approval</h2>
            @forelse ($pending as $c)
                <div style="border-bottom:1px solid var(--line);padding:8px 0" dir="auto">
                    <div><strong>{{ $c->author_name }}</strong>
                        <span class="meta">on <a href="{{ $c->post->url() }}">{{ $c->post->title ?: $c->post->excerpt(50) }}</a> · {{ $c->created_at->diffForHumans() }}
                        @if ($c->visitor?->email) · {{ $c->visitor->email }} @endif
                        @if ($c->visitor?->phone) · {{ $c->visitor->phone }} @endif
                        @if ($c->client_name) · via {{ $c->client_name }} @endif</span></div>
                    <div style="white-space:pre-line">{{ $c->body }}</div>
                    <form method="post" action="{{ route('dashboard.moderate', $c) }}" style="display:flex;gap:6px;margin-top:6px">
                        @csrf
                        <button class="btn small" name="action" value="approve">Approve</button>
                        <button class="btn small secondary" name="action" value="reject">Reject</button>
                        <button class="btn small secondary" name="action" value="spam">Spam</button>
                        <button class="btn small secondary" name="action" value="delete" onclick="return confirm('Delete this comment?')">Delete</button>
                    </form>
                </div>
            @empty
                <p class="meta">Nothing waiting.</p>
            @endforelse
        </div>

        <div class="card">
            <h2 style="margin-top:0">Connected apps</h2>
            @forelse ($apps as $app)
                <div style="display:flex;justify-content:space-between;align-items:center;padding:6px 0">
                    <div><strong>{{ $app['client']->name }}</strong> <span class="meta">signed in {{ $app['last']?->diffForHumans() }}</span></div>
                    <form method="post" action="{{ route('dashboard.revoke', $app['client']->getKey()) }}">@csrf<button class="btn small secondary">Remove access</button></form>
                </div>
            @empty
                <p class="meta">No assistant is connected yet.</p>
            @endforelse
        </div>
    </main>

    <aside class="side">
        <div class="card">
            <h3>Site</h3>
            <table>@foreach ($stats as $label => $value)<tr><td>{{ $label }}</td><td><strong>{{ $value }}</strong></td></tr>@endforeach</table>
        </div>
        <div class="card">
            <h3>Site icon</h3>
            <div class="avatar-edit">
                <img src="{{ \App\Models\Setting::siteIcon()['custom'] ? \App\Models\Setting::siteIcon()[192] : asset('favicon.svg') }}" alt="" width="56" height="56" style="border-radius:12px;flex-shrink:0">
                <div>
                    <p class="meta" style="margin-top:0">Shown in the browser tab, on phones' home screens and next to the site name. A square picture works best.</p>
                    <form method="post" action="{{ route('dashboard.site-icon') }}" enctype="multipart/form-data">
                        @csrf
                        <input type="file" name="icon" accept="image/png,image/jpeg,image/webp,image/gif" required>
                        <p><button class="btn small" type="submit">Upload icon</button></p>
                    </form>
                    @if (\App\Models\Setting::siteIcon()['custom'])
                        <form method="post" action="{{ route('dashboard.site-icon') }}">@csrf<input type="hidden" name="remove" value="1"><button type="submit" class="link-danger">Use the default icon</button></form>
                    @endif
                </div>
            </div>
        </div>
        <div class="card">
            <h3>Your profile in the sidebar</h3>
            <p class="meta">Your picture and name come from <a href="{{ route('account') }}">your account</a>. The About text and the links show only when filled in.</p>
            <form method="post" action="{{ route('dashboard.profile') }}">
                @csrf
                <label for="about">About you</label>
                <textarea id="about" name="about" rows="4" dir="auto" placeholder="A few lines about yourself. Markdown works.">{{ old('about', $aboutText) }}</textarea>
                <details @if ($social || $errors->has('social')) open @endif><summary class="meta" style="cursor:pointer">Social links</summary>
                    @foreach (\App\Models\Setting::SOCIAL as $key => $label)
                        <label for="social-{{ $key }}">{{ $label }}</label>
                        <input type="text" id="social-{{ $key }}" name="social[{{ $key }}]" value="{{ old('social.'.$key, $social[$key] ?? '') }}" placeholder="{{ $key === 'whatsapp' ? 'Phone number or link' : 'https://' }}" dir="ltr">
                    @endforeach
                </details>
                <p><button class="btn" type="submit">Save profile</button></p>
            </form>
        </div>
        <div class="card">
            <h3>Pinned posts</h3>
            @forelse ($pinned as $p)
                <div class="pin-row">
                    <span class="pin-n">{{ $p->pinned_order }}</span>
                    <a href="{{ $p->url() }}" dir="auto">{{ \Illuminate\Support\Str::limit($p->title ?: $p->excerpt(60), 50) }}</a>
                    <form method="post" action="{{ route('post.pin', $p) }}">@csrf
                        @unless ($loop->first)<button class="linkbtn" name="action" value="up" title="Move up">↑</button>@endunless
                        @unless ($loop->last)<button class="linkbtn" name="action" value="down" title="Move down">↓</button>@endunless
                        <button class="linkbtn" name="action" value="unpin" title="Unpin">Unpin</button>
                    </form>
                </div>
            @empty
                <p class="meta">None yet. Use Pin under a post to show it at the top of the sidebar.</p>
            @endforelse
        </div>
        <div class="card">
            <h3>Settings</h3>
            <form method="post" action="{{ route('dashboard.settings') }}">
                @csrf
                <label>Site title</label>
                <input type="text" name="site_title" value="{{ $settings['site_title'] }}" required>
                <label>Description</label>
                <textarea name="site_description" rows="3">{{ $settings['site_description'] }}</textarea>
                <h4 class="set-group">Comments</h4>
                <label class="check"><input type="checkbox" name="comments_enabled" value="1" @checked($settings['comments_enabled'])> Allow comments</label>
                <label class="check"><input type="checkbox" name="allow_anonymous_comments" value="1" @checked(! $settings['require_email_for_comments'])> Allow anonymous comments (no account or email needed)</label>
                <label class="check"><input type="checkbox" name="moderate_unverified" value="1" @checked($settings['moderate_unverified'])> Hold comments without a confirmed email for my approval</label>
                <label class="check"><input type="checkbox" name="moderate_all" value="1" @checked($settings['moderate_all'])> Hold every comment for my approval</label>
                <h4 class="set-group">People</h4>
                <label class="check"><input type="checkbox" name="registration_enabled" value="1" @checked($settings['registration_enabled'])> Let people join with their name and email (they confirm by an email link)</label>
                <label class="check"><input type="checkbox" name="likes_enabled" value="1" @checked($settings['likes_enabled'])> Allow likes</label>
                <p><button class="btn" type="submit">Save</button></p>
            </form>
        </div>
        <div class="card">
            <h3>Your account</h3>
            <p class="meta">Two-factor sign-in: {{ auth()->user()->hasTwoFactor() ? 'on' : 'off' }} · {{ count(auth()->user()->two_factor_recovery_codes ?? []) }} recovery codes left</p>
            <p class="meta">Your name: <strong>{{ auth()->user()->name }}</strong></p>
            <p><a class="btn small secondary" href="{{ route('account') }}">Change name, recovery codes</a></p>
        </div>
        <div class="card">
            <h3>Ownbook {{ config('app.version') }}</h3>
            <p><a class="btn small secondary" href="{{ route('updates') }}">Updates</a></p>
        </div>
    </aside>
</div>
@endsection
