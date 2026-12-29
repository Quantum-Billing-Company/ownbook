<?php

namespace App\Http\Middleware;

use App\Models\Post;
use App\Support\ActivityPub\Federation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * When a fediverse server asks for the home page or a post's page as ActivityPub
 * (someone pasted the address into Mastodon's search), answer with the profile or
 * the post instead of the web page.
 */
class ActivityPubNegotiation
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && Federation::wantsActivityJson($request) && Federation::enabled()) {
            $route = $request->route();
            if ($route?->getName() === 'home' && ! $request->query()) {
                return Federation::response(Federation::actor());
            }
            if ($route?->getName() === 'post.show') {
                $post = Post::where('slug', (string) $route->parameter('slug'))->first();
                if ($post && Federation::isFederatable($post)) {
                    return Federation::response(['@context' => Federation::context()] + Federation::note($post));
                }
            }
        }

        $response = $next($request);
        if ($request->route()?->getName() === 'home' || $request->route()?->getName() === 'post.show') {
            $response->headers->set('Vary', trim($response->headers->get('Vary').', Accept', ', '));
        }

        return $response;
    }
}
