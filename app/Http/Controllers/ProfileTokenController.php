<?php

namespace App\Http\Controllers;

use App\Mcp\Support\OAuthAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;

/**
 * Self-service personal access tokens for the signed-in user, managed from
 * the profile page. Every query goes through `$request->user()->tokens()`,
 * so users can only ever see or revoke their own tokens.
 */
class ProfileTokenController extends Controller
{
    /**
     * List the user's tokens (JSON, loaded by the profile page via axios).
     */
    public function index(Request $request): JsonResponse
    {
        $tokens = $request->user()->tokens()
            ->orderByDesc('created_at')
            ->get()
            ->map(fn ($token) => [
                'id' => $token->id,
                'name' => $token->name,
                'abilities' => $token->abilities,
                'last_used_at' => $token->last_used_at?->toIso8601String(),
                'created_at' => $token->created_at?->toIso8601String(),
            ]);

        return response()->json(['data' => $tokens]);
    }

    /**
     * Create a token and flash its plaintext value once.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'abilities' => ['sometimes', 'array'],
            'abilities.*' => [Rule::in(['read', 'write', 'manage'])],
        ]);

        // Every token can read. Each level includes the ones below it, the
        // same levels the MCP OAuth consent screen offers (OAuthAccess):
        // write adds content changes, manage adds structural changes (boards,
        // columns, custom fields, labels, members). Team roles still apply.
        $requested = $validated['abilities'] ?? [];
        $level = match (true) {
            in_array('manage', $requested, true) => 'manage',
            in_array('write', $requested, true) => 'write',
            default => 'read',
        };

        $token = $request->user()->createToken($validated['name'], OAuthAccess::LEVELS[$level]);

        return Redirect::back()
            ->with('success', 'API token created. Copy it now — it won\'t be shown again.')
            ->with('token', $token->plainTextToken);
    }

    /**
     * Revoke one of the user's own tokens.
     */
    public function destroy(Request $request, int $token): RedirectResponse
    {
        $request->user()->tokens()->whereKey($token)->firstOrFail()->delete();

        return Redirect::back()->with('success', 'API token revoked.');
    }
}
