@if ($siteSettings['show_get_site_box'] ?? true)
    @unless (request()->routeIs('get-ownbook'))
        <div class="card get-site">
            <h3>{{ __('Want a site like this?') }}</h3>
            <p class="meta" style="margin:0">{{ __('Get it here for free.') }}</p>
            <a class="btn small" href="{{ route('get-ownbook') }}">{{ __('Get your free site') }}</a>
        </div>
    @endunless
@endif
