<?php

use App\Http\Middleware\EnsureOwner;
use App\Http\Middleware\OwnerApiKey;
use App\Mcp\Servers\OwnerServer;
use App\Mcp\Servers\PublicServer;
use Laravel\Mcp\Facades\Mcp;

// OAuth discovery (/.well-known/...) and dynamic client registration (/oauth/register)
// so Claude, ChatGPT and other MCP clients can sign the owner in.
Mcp::oauthRoutes();

// Public endpoint: no login. Visitors' AI assistants read, like, comment and share.
Mcp::web('/mcp', PublicServer::class)
    ->middleware('throttle:mcp-public');

// Owner endpoint: OAuth 2.1 (Passport), or an owner API key made in the dashboard
// (Authorization: Bearer obk_...). Full control of the site.
Mcp::web('/mcp/owner', OwnerServer::class)
    ->middleware([OwnerApiKey::class, 'auth:api', EnsureOwner::class, 'throttle:mcp-owner']);

// WebMCP: the same owner tools for an assistant running inside the owner's own browser
// (navigator.modelContext). It uses the owner's signed-in session and the page's CSRF token.
Mcp::web('/webmcp/owner', OwnerServer::class)
    ->middleware(['web', 'auth', EnsureOwner::class, 'throttle:mcp-webmcp']);
