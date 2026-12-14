<?php

namespace App\Http\Controllers\Mcp;

use App\Mcp\Support\OAuthAccess;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Laravel\Passport\Client;
use Laravel\Passport\Http\Controllers\AuthorizationController;
use Laravel\Passport\Scope;

/**
 * GET /oauth/authorize: starts an MCP client's sign-in (authorization code
 * + PKCE) and shows the consent screen, Inertia page OAuth/Authorize.
 *
 * The route sits behind the normal web login (web + auth middleware), so
 * SAML and OIDC users sign in through SSO first. Approving is handled by
 * OAuthApproveController, denying by Passport's DenyAuthorizationController.
 */
class OAuthAuthorizationController extends AuthorizationController
{
    /**
     * Always ask. Passport would skip the consent screen when an earlier
     * token already covers the requested scopes, but clients request only
     * "mcp:use": the access level is chosen on the consent screen, so a
     * silent approval would issue a token without read/write/manage.
     *
     * @param  Scope[]  $scopes
     */
    protected function hasGrantedScopes(Authenticatable $user, Client $client, array $scopes): bool
    {
        return false;
    }

    /**
     * Passport's authorization view (registered in McpOAuthServiceProvider).
     *
     * @param  array{client: Client, user: Authenticatable, scopes: Scope[], request: Request, authToken: string}  $parameters
     */
    public static function consentPage(array $parameters): Responsable
    {
        $client = $parameters['client'];
        $request = $parameters['request'];
        $redirectUri = (string) $request->query('redirect_uri', $client->redirect_uris[0] ?? '');
        $requested = collect($parameters['scopes'])->pluck('id')->all();

        return Inertia::render('OAuth/Authorize', [
            'client' => [
                'id' => $client->getKey(),
                'name' => $client->name,
                'redirect_host' => parse_url($redirectUri, PHP_URL_HOST) ?: $redirectUri,
            ],
            'levels' => array_keys(OAuthAccess::LEVELS),
            'requestedLevel' => OAuthAccess::levelFor($requested) ?? OAuthAccess::DEFAULT_LEVEL,
            'authToken' => $parameters['authToken'],
            'csrfToken' => csrf_token(),
            'approveUrl' => route('passport.authorizations.approve'),
            'denyUrl' => route('passport.authorizations.deny'),
        ]);
    }
}
