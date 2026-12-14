<?php

use App\Http\Controllers\Mcp\OAuthApproveController;
use App\Http\Controllers\Mcp\OAuthAuthorizationController;
use App\Mcp\Servers\PulseBoardServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Passport\Http\Controllers\AccessTokenController;
use Laravel\Passport\Http\Controllers\DenyAuthorizationController;

/*
 * MCP (Model Context Protocol) server for AI agents. Loaded by
 * laravel/mcp's service provider, which registers it before the web
 * routes, so the first path segments used here ("mcp", "oauth",
 * ".well-known") are also reserved team slugs (see UniqueSlug).
 *
 * Authenticates with Sanctum personal access tokens, like the v1 API, and,
 * when MCP_OAUTH_ENABLED is on, with OAuth access tokens issued by Passport
 * to clients such as Claude.ai and Claude Desktop. Token abilities (Sanctum)
 * and scopes (Passport) share the names read/write/manage and are enforced
 * per tool (see App\Mcp\Tools\PulseBoardTool).
 */
if (config('mcp_server.enabled')) {
    $oauth = (bool) config('mcp_server.oauth.enabled');

    Mcp::web('/mcp', PulseBoardServer::class)
        ->middleware([$oauth ? 'auth:sanctum,passport' : 'auth:sanctum', 'ensure.active', 'throttle:mcp'])
        ->name('mcp');

    if ($oauth) {
        // Protected-resource and authorization-server metadata
        // (/.well-known/oauth-*) and dynamic client registration
        // (POST /oauth/register, public clients only).
        Route::middleware('throttle:mcp-oauth')->group(function () {
            Mcp::oauthRoutes();
        });

        // Passport's endpoints, registered here instead of by Passport
        // (Passport::ignoreRoutes()) so only the authorization code flow is
        // exposed. Route names are Passport's, which laravel/mcp's metadata uses.
        Route::post('/oauth/token', [AccessTokenController::class, 'issueToken'])
            ->middleware('throttle:mcp-oauth-token')
            ->name('passport.token');

        Route::middleware(['web', 'auth'])->group(function () {
            Route::get('/oauth/authorize', [OAuthAuthorizationController::class, 'authorize'])
                ->name('passport.authorizations.authorize');
            Route::post('/oauth/authorize', OAuthApproveController::class)
                ->name('passport.authorizations.approve');
            Route::delete('/oauth/authorize', [DenyAuthorizationController::class, 'deny'])
                ->name('passport.authorizations.deny');
        });
    }
}
