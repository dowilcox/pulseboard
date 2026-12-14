<?php

namespace App\Http\Controllers;

use App\Mcp\Support\OAuthAccess;
use App\Models\OAuthAccessToken;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Redirect;

/**
 * Apps the signed-in user connected to the MCP server with OAuth (Claude.ai,
 * Claude Desktop, ...), listed on Profile → API tokens next to personal
 * access tokens. Every query goes through $request->user(), so users only
 * see or revoke their own connections.
 */
class ProfileOAuthAppController extends Controller
{
    /**
     * List connected apps (JSON, loaded by the profile page via axios).
     * An app counts as connected while it holds an access token, or a
     * refresh token for one, that is neither revoked nor expired.
     */
    public function index(Request $request): JsonResponse
    {
        $apps = $this->activeTokens($request)
            ->with('client:id,name')
            ->orderByDesc('created_at')
            ->get()
            ->groupBy('client_id')
            ->map(function (Collection $tokens) {
                /** @var OAuthAccessToken $latest */
                $latest = $tokens->first();

                return [
                    'id' => $latest->client_id,
                    'name' => $latest->client?->name ?? 'Unknown app',
                    'access' => OAuthAccess::levelFor($latest->scopes ?? []),
                    'connected_at' => $tokens->min('created_at')?->toIso8601String(),
                    'last_active_at' => $latest->created_at?->toIso8601String(),
                ];
            })
            ->values();

        return response()->json([
            'enabled' => (bool) config('mcp_server.enabled') && (bool) config('mcp_server.oauth.enabled'),
            'data' => $apps,
        ]);
    }

    /**
     * Disconnect an app: revoke all of the user's tokens for it. The app has
     * to go through sign-in and consent again to reconnect.
     */
    public function destroy(Request $request, string $client): RedirectResponse
    {
        abort_unless($this->activeTokens($request)->where('client_id', $client)->exists(), 404);

        $request->user()->revokeOAuthAccess($client);

        return Redirect::back()->with('success', 'App disconnected.');
    }

    /**
     * @return Builder<OAuthAccessToken>
     */
    private function activeTokens(Request $request): Builder
    {
        return $request->user()->oauthAccessTokens()->getQuery()
            ->where('revoked', false)
            ->where(fn (Builder $query) => $query
                ->where('expires_at', '>', now())
                ->orWhereHas('refreshToken', fn (Builder $refresh) => $refresh
                    ->where('revoked', false)
                    ->where('expires_at', '>', now())));
    }
}
