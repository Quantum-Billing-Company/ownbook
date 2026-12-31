{{-- The sections are in site/sidebar/, in the order the owner chose (Setting::sidebarOrder). --}}
<aside class="side">
    @foreach (\App\Models\Setting::sidebarOrder() as $section)
        @include('site.sidebar.'.$section)
    @endforeach
</aside>
