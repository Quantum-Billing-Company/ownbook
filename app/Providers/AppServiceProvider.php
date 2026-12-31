<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use App\Models\Category;
use App\Models\Hashtag;
use App\Models\Page;
use App\Models\Setting;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Older MySQL/MariaDB on shared hosts limit index length; 191 characters fits utf8mb4.
        \Illuminate\Support\Facades\Schema::defaultStringLength(191);

        // On shared hosting the app is often served through a root .htaccess that
        // rewrites into public/. Pin generated URLs to APP_URL so they never contain /public.
        $appUrl = (string) config('app.url');
        if ($appUrl !== '' && ! $this->app->runningInConsole()) {
            URL::forceRootUrl(rtrim($appUrl, '/'));
            if (str_starts_with($appUrl, 'https://')) {
                URL::forceScheme('https');
            }
        }

        Passport::authorizationView('auth.authorize');
        Passport::tokensExpireIn(now()->addDays(30));
        Passport::refreshTokensExpireIn(now()->addYear());

        View::composer('layouts.app', function ($view) {
            $view->with('siteSettings', Setting::all_values())
                ->with('menuPages', Page::linkedIn('show_in_menu'))
                ->with('footerPages', Page::linkedIn('show_in_footer'));
        });

        View::composer(['site._sidebar', 'auth.authorize', 'site.verify', 'site.verified', 'site.post', 'site.feed', 'site._post_card', 'dashboard', 'auth.*', 'account.*'], function ($view) {
            $view->with('siteSettings', Setting::all_values());
        });

        View::composer('site._sidebar', function ($view) {
            $view->with('sideOwner', \App\Models\User::owner())
                ->with('sideAbout', Page::about())
                ->with('sidePages', Page::linkedIn('show_in_sidebar'))
                ->with('sideSocial', Setting::socialLinks())
                ->with('sidePinned', \App\Models\Post::published()->pinned()->with('attachments')->limit(10)->get())
                ->with('sideCategories', Category::withCount(['posts' => fn ($q) => $q->published()])->orderByDesc('posts_count')->limit(15)->get()->filter(fn ($c) => $c->posts_count > 0))
                ->with('sideHashtags', Hashtag::withCount(['posts' => fn ($q) => $q->published()])->orderByDesc('posts_count')->limit(25)->get()->filter(fn ($h) => $h->posts_count > 0));
        });

        RateLimiter::for('mcp-public', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));
        RateLimiter::for('mcp-owner', fn (Request $request) => Limit::perMinute(600)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
        RateLimiter::for('register', fn (Request $request) => [Limit::perMinute(3)->by($request->ip()), Limit::perHour(10)->by($request->ip())]);
        RateLimiter::for('mcp-webmcp', fn (Request $request) => Limit::perMinute(300)->by($request->user()?->id ?: $request->ip()));
    }
}
