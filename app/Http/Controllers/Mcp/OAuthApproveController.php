<?php

namespace App\Http\Controllers\Mcp;

use App\Mcp\Support\OAuthAccess;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Laravel\Passport\Bridge\Scope;
use Laravel\Passport\Http\Controllers\ConvertsPsrResponses;
use Laravel\Passport\Http\Controllers\HandlesOAuthErrors;
use Laravel\Passport\Http\Controllers\RetrievesAuthRequestFromSession;
use Laravel\Passport\Passport;
use League\OAuth2\Server\AuthorizationServer;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * POST /oauth/authorize: the user approved an MCP client on the consent
 * screen. Replaces the scopes the client asked for with the access level
 * the user chose (OAuthAccess), then lets Passport issue the authorization
 * code and redirect back to the client.
 *
 * Replaces Passport's ApproveAuthorizationController, which can only grant
 * exactly what the client requested.
 */
class OAuthApproveController
{
    use ConvertsPsrResponses, HandlesOAuthErrors, RetrievesAuthRequestFromSession;

    public function __construct(
        protected AuthorizationServer $server,
    ) {}

    public function __invoke(Request $request, ResponseInterface $psrResponse): Response
    {
        $level = $request->validate([
            'access' => ['required', 'string', Rule::in(array_keys(OAuthAccess::LEVELS))],
        ])['access'];

        $authRequest = $this->getAuthRequestFromSession($request);

        // The request was started by whoever was signed in at GET /oauth/authorize.
        abort_unless(
            (string) $authRequest->getUser()?->getIdentifier() === (string) $request->user()->getAuthIdentifier(),
            403,
            'This sign-in request was started by another user.',
        );

        $authRequest->setScopes(array_map(
            fn (string $scope) => new Scope($scope),
            OAuthAccess::scopesFor($level),
        ));
        $authRequest->setAuthorizationApproved(true);

        // Keeps the client from being pruned as an unused registration
        // (mcp:prune-oauth-clients).
        Passport::clientModel()::query()
            ->whereKey($authRequest->getClient()->getIdentifier())
            ->update(['last_authorized_at' => now()]);

        return $this->withErrorHandling(fn () => $this->convertResponse(
            $this->server->completeAuthorizationRequest($authRequest, $psrResponse)
        ));
    }
}
