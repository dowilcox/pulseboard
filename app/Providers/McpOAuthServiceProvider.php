<?php

namespace App\Providers;

use App\Http\Controllers\Mcp\OAuthAuthorizationController;
use App\Mcp\Support\OAuthAccess;
use App\Models\OAuthAccessToken;
use Carbon\CarbonInterval;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;

/**
 * Laravel Passport setup for OAuth sign-in to the MCP server.
 *
 * Passport is only used as the OAuth authorization server for /mcp (see
 * routes/ai.php, where its routes are registered when MCP_OAUTH_ENABLED is
 * on). Its own routes, JSON API, device flow and personal access tokens are
 * not used: the REST API and personal tokens stay on Sanctum.
 */
class McpOAuthServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Runs before PassportServiceProvider::boot() registers its routes.
        Passport::ignoreRoutes();

        // Passport gives its own AuthorizationController the configured
        // stateful guard; the subclass needs the same contextual binding.
        $this->app->when(OAuthAuthorizationController::class)
            ->needs(StatefulGuard::class)
            ->give(fn () => Auth::guard(config('passport.guard', 'web')));
    }

    public function boot(): void
    {
        Passport::$deviceCodeGrantEnabled = false;
        Passport::useTokenModel(OAuthAccessToken::class);

        // laravel/mcp adds its "mcp:use" scope to these once the app has booted.
        Passport::tokensCan(OAuthAccess::scopeDescriptions());

        Passport::tokensExpireIn(CarbonInterval::minutes(max(1, (int) config('mcp_server.oauth.access_token_ttl', 60))));
        Passport::refreshTokensExpireIn(CarbonInterval::days(max(1, (int) config('mcp_server.oauth.refresh_token_ttl', 30))));

        Passport::authorizationView(OAuthAuthorizationController::consentPage(...));

        // Public endpoints: metadata (GET) and dynamic client registration (POST).
        RateLimiter::for('mcp-oauth', function (Request $request) {
            return $request->isMethod('POST')
                ? Limit::perMinute(10)->by('mcp-oauth-register:'.$request->ip())
                : Limit::perMinute(120)->by('mcp-oauth-metadata:'.$request->ip());
        });

        // Token endpoint. Keyed by client as well as IP: a hosted client such as
        // Claude.ai refreshes every user's tokens from the same few addresses.
        RateLimiter::for('mcp-oauth-token', function (Request $request) {
            return Limit::perMinute(60)->by('mcp-oauth-token:'.$request->ip().'|'.$request->input('client_id'));
        });
    }
}
