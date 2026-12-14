<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Laravel\Passport\Token;

/**
 * Passport's access token model (registered with Passport::useTokenModel()).
 *
 * Adds a read-only "abilities" attribute mirroring the token's scopes, so
 * code written for Sanctum tokens ($user->currentAccessToken()->abilities,
 * e.g. the MCP whoami tool) reports the same read/write/manage names for
 * OAuth-connected clients. See App\Mcp\Support\OAuthAccess.
 */
class OAuthAccessToken extends Token
{
    /**
     * @return Attribute<list<string>, never>
     */
    protected function abilities(): Attribute
    {
        return Attribute::get(fn () => array_values($this->scopes ?? []));
    }
}
