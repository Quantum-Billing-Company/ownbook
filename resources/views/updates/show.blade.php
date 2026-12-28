@extends('layouts.app', ['title' => __('Updates')])

@section('body')
<div class="layout">
    <main>
        @if (session('status'))<div class="alert ok">{{ __(session('status')) }}</div>@endif
        @if ($errors->any())<div class="alert err">{{ __($errors->first()) }}</div>@endif

        <div class="card">
            <h2 style="margin-top:0">{{ __('Update Ownbook') }}</h2>
            <p>{{ __('You are running version :version.', ['version' => $version]) }}</p>

            @if (! $releaseInstall)
                <p>{{ __('This copy runs from a plain folder (a git checkout), so it updates the usual way:') }} <code>git pull</code>, <code>composer install --no-dev</code>, <code>php artisan migrate --force</code>.</p>
            @elseif ($ticket)
                <p>{{ __('Version :version is unpacked, and all :count of its files match their checksums.', ['version' => $ticket['release'], 'count' => number_format($ticket['files'])]) }}</p>
                <p>{{ __('Installing it puts the site into maintenance mode for a moment, updates the database tables, rebuilds the caches and switches to the new version. If the site does not answer afterwards, it goes back to version :version by itself. Database changes are not undone.', ['version' => $version]) }}</p>
                <form method="post" action="{{ url('/ownbook-update') }}">
                    <input type="hidden" name="token" value="{{ $ticket['token'] }}">
                    <p><button class="btn" type="submit">{{ __('Install version :version', ['version' => $ticket['release']]) }}</button></p>
                </form>
                <p class="meta">{{ __('This step stays open for 15 minutes.') }}</p>
            @else
                @if (! $hasZip)
                    <p class="err">{{ __("This host has no PHP zip extension, so updates can't be unpacked here. Ask your host to turn on the zip extension.") }}</p>
                @endif
                <p>{{ __("Download the newest ownbook-<version>.zip from the project's releases page, then give it to this page. Your posts, uploads and settings stay where they are.") }}</p>
                <form method="post" action="{{ route('updates.prepare') }}" enctype="multipart/form-data">
                    @csrf
                    <label>{{ __('Release zip (this host takes uploads up to :size)', ['size' => $uploadLimit]) }}</label>
                    <input type="file" name="release_zip" accept=".zip,application/zip">
                    @if ($zips)
                        <label>{{ __('Or one already in shared/updates') }}</label>
                        <select name="waiting">
                            <option value="">{{ __('Choose…') }}</option>
                            @foreach ($zips as $zip)<option value="{{ $zip }}">{{ $zip }}</option>@endforeach
                        </select>
                    @endif
                    <p><button class="btn" type="submit">{{ __('Check and unpack') }}</button></p>
                </form>
                <p class="meta">{{ __("If the zip is bigger than the upload limit, put it in the shared/updates folder with FTP or your host's file manager, then pick it here.") }}</p>
            @endif
        </div>
    </main>

    <aside class="side">
        @if ($releaseInstall)
            <div class="card">
                <h3>{{ __('Versions on this server') }}</h3>
                <ul>@foreach ($releases as $r)<li>{{ $r }}@if ($r === $version) ({{ __('running') }})@endif</li>@endforeach</ul>
                <p class="meta">{{ __('The running version and the one before it are kept. Older ones are removed after an update.') }}</p>
            </div>
        @endif
        <div class="card">
            <h3>{{ __('Caches') }}</h3>
            <p class="meta">{{ __('The site caches its settings, routes and pages. After you edit the .env file by hand, rebuild them.') }}</p>
            <form method="post" action="{{ route('updates.caches') }}">@csrf<button class="btn small secondary">{{ __('Rebuild caches') }}</button></form>
        </div>
        <p><a href="{{ route('dashboard') }}">{{ __('Back to the dashboard') }}</a></p>
    </aside>
</div>
@endsection
