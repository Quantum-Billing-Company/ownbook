<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets /mcp/owner accept an owner API key (Authorization: Bearer obk_...) as well as an
 * OAuth token. A valid key signs the owner in for this request only; a wrong, expired or
 * revoked key gets a 401 that says so. Other tokens go on to the normal OAuth check.
 */
class OwnerApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        if (is_string($token) && str_starts_with($token, ApiKey::PREFIX)) {
            $owner = ApiKey::ownerFor($token);
            if (! $owner) {
                // Say so plainly: the key arrived but is wrong, expired or revoked.
                return response()->json([
                    'error' => 'invalid_token',
                    'error_description' => 'This Ownbook API key is not valid. It may be mistyped, expired or revoked. Make a new one in the dashboard.',
                ], 401, ['WWW-Authenticate' => 'Bearer error="invalid_token"']);
            }
            Auth::guard('api')->setUser($owner);
            Auth::shouldUse('api');
        }

        return $next($request);
    }
}
