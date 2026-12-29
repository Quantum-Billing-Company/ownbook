<?php

use App\Support\ReleaseLayout;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

$application = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            \Illuminate\Support\Facades\Route::group([], __DIR__.'/../routes/activitypub.php');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
        $middleware->appendToGroup('web', \App\Http\Middleware\SignOutBlocked::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\SetLocale::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Expired or revoked tokens are normal for MCP clients; keep them out of the error log.
        $exceptions->dontReport([
            \League\OAuth2\Server\Exception\OAuthServerException::class,
            \Laravel\Passport\Exceptions\OAuthServerException::class,
        ]);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('mcp', 'mcp/*', 'webmcp/*', 'api/*', 'oauth/token', 'oauth/register', '.well-known/*') || $request->expectsJson(),
        );

        // The owner MCP endpoint must answer 401 (never a login redirect) so clients start OAuth.
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('mcp', 'mcp/*', 'webmcp/*', 'api/*')) {
                return response()->json(['error' => 'unauthorized', 'error_description' => 'Sign in as the site owner to use this endpoint.'], 401);
            }
        });

        // An upload bigger than the host's post_max_size arrives empty; say so plainly.
        $exceptions->render(function (\Illuminate\Http\Exceptions\PostTooLargeException $e, Request $request) {
            $limit = ini_get('post_max_size') ?: 'the host limit';
            $message = $request->is('dashboard/updates')
                ? 'The zip is bigger than this host lets you upload ('.$limit.'). Put it in the shared/updates folder with FTP or your host\'s file manager, then pick it on this page.'
                : 'The upload is bigger than this host allows ('.$limit.' in total). Try fewer or smaller files.';
            if ($request->is('mcp', 'mcp/*', 'webmcp/*', 'api/*') || $request->expectsJson()) {
                return response()->json(['error' => 'too_large', 'message' => $message], 413);
            }

            return redirect()->back()->withErrors(['upload' => $message]);
        });
    })->create();

// A release install reads shared/.env and keeps its data in shared/ (see ReleaseLayout).
return ReleaseLayout::apply($application);
