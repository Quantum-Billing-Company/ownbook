<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureOwner
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->is_owner) {
            if ($request->is('mcp', 'mcp/*', 'webmcp/*') || $request->expectsJson()) {
                return response()->json(['error' => 'forbidden', 'error_description' => 'Only the site owner can use this endpoint.'], 403);
            }
            abort(403, 'Only the site owner can open this page.');
        }

        return $next($request);
    }
}
