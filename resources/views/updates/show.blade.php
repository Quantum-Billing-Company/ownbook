@extends('layouts.app', ['title' => 'Updates'])

@section('body')
<div class="layout">
    <main>
        @if (session('status'))<div class="alert ok">{{ session('status') }}</div>@endif
        @if ($errors->any())<div class="alert err">{{ $errors->first() }}</div>@endif

        <div class="card">
            <h2 style="margin-top:0">Update Ownbook</h2>
            <p>You are running version <strong>{{ $version }}</strong>.</p>

            @if (! $releaseInstall)
                <p>This copy runs from a plain folder (a git checkout), so it updates the usual way: <code>git pull</code>, <code>composer install --no-dev</code>, then <code>php artisan migrate --force</code>.</p>
            @elseif ($ticket)
                <p>Version <strong>{{ $ticket['release'] }}</strong> is unpacked, and all {{ number_format($ticket['files']) }} of its files match their checksums.</p>
                <p>Installing it puts the site into maintenance mode for a moment, updates the database tables, rebuilds the caches and switches to the new version. If the site does not answer afterwards, it goes back to version {{ $version }} by itself. Database changes are not undone.</p>
                <form method="post" action="{{ url('/ownbook-update') }}">
                    <input type="hidden" name="token" value="{{ $ticket['token'] }}">
                    <p><button class="btn" type="submit">Install version {{ $ticket['release'] }}</button></p>
                </form>
                <p class="meta">This step stays open for 15 minutes.</p>
            @else
                @if (! $hasZip)
                    <p class="err">This host has no PHP zip extension, so updates can't be unpacked here. Ask your host to turn on the zip extension.</p>
                @endif
                <p>Download the newest <strong>ownbook-&lt;version&gt;.zip</strong> from the project's releases page, then give it to this page. Your posts, uploads and settings stay where they are.</p>
                <form method="post" action="{{ route('updates.prepare') }}" enctype="multipart/form-data">
                    @csrf
                    <label>Release zip (this host takes uploads up to {{ $uploadLimit }})</label>
                    <input type="file" name="release_zip" accept=".zip,application/zip">
                    @if ($zips)
                        <label>Or one already in shared/updates</label>
                        <select name="waiting">
                            <option value="">Choose…</option>
                            @foreach ($zips as $zip)<option value="{{ $zip }}">{{ $zip }}</option>@endforeach
                        </select>
                    @endif
                    <p><button class="btn" type="submit">Check and unpack</button></p>
                </form>
                <p class="meta">If the zip is bigger than the upload limit, put it in the <code>shared/updates</code> folder with FTP or your host's file manager, then pick it here.</p>
            @endif
        </div>
    </main>

    <aside class="side">
        @if ($releaseInstall)
            <div class="card">
                <h3>Versions on this server</h3>
                <ul>@foreach ($releases as $r)<li>{{ $r }}@if ($r === $version) (running)@endif</li>@endforeach</ul>
                <p class="meta">The running version and the one before it are kept. Older ones are removed after an update.</p>
            </div>
        @endif
        <div class="card">
            <h3>Caches</h3>
            <p class="meta">The site caches its settings, routes and pages. After you edit the .env file by hand, rebuild them.</p>
            <form method="post" action="{{ route('updates.caches') }}">@csrf<button class="btn small secondary">Rebuild caches</button></form>
        </div>
        <p><a href="{{ route('dashboard') }}">Back to the dashboard</a></p>
    </aside>
</div>
@endsection
