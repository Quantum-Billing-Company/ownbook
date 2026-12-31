@if (\App\Support\ActivityPub\Federation::enabled())
    @php($apHandle = \App\Support\ActivityPub\Federation::handle())
    <div class="card fedi-card">
        <h3>{{ __('Follow on Mastodon') }}</h3>
        <p class="meta" style="margin-top:0">{{ __('Follow this site from Mastodon, Threads or another fediverse app. Search for:') }}</p>
        <code id="fedi-handle" dir="ltr">{{ $apHandle }}</code>
        <button type="button" class="btn small secondary fedi-copy" data-copied="{{ __('Copied') }}" hidden>{{ __('Copy') }}</button>
        <form method="get" action="{{ route('ap.remote-follow') }}" class="fedi-form">
            <label for="fedi-server" class="meta">{{ __('Or type your server and follow from there:') }}</label>
            <div class="fedi-row">
                <input type="text" id="fedi-server" name="server" placeholder="mastodon.social" dir="ltr" autocomplete="off" autocapitalize="off" spellcheck="false" required>
                <button type="submit" class="btn small">{{ __('Follow') }}</button>
            </div>
            @error('follow')<p class="meta" style="color:var(--red,#c00)">{{ $message }}</p>@enderror
        </form>
        <script>
        (function () {
            var b = document.currentScript.parentNode.querySelector('.fedi-copy');
            if (!b || !navigator.clipboard) return;
            b.hidden = false;
            b.addEventListener('click', function () {
                navigator.clipboard.writeText(document.getElementById('fedi-handle').textContent.trim()).then(function () {
                    var t = b.textContent; b.textContent = b.getAttribute('data-copied'); setTimeout(function () { b.textContent = t; }, 1500);
                });
            });
        })();
        </script>
    </div>
@endif
