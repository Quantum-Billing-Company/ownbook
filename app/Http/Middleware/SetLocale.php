<?php

namespace App\Http\Middleware;

use App\Support\Locales;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Use the visitor's chosen language (cookie from the language menu), or else the
 * site's default language chosen by the owner.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $code = $request->cookie(Locales::COOKIE);
        if (! Locales::valid($code)) {
            try {
                $code = Locales::siteDefault();
            } catch (\Throwable) {
                $code = 'en'; // before the database exists
            }
        }

        App::setLocale($code);
        \Illuminate\Support\Carbon::setLocale($code);

        return $next($request);
    }
}
