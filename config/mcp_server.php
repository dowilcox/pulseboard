<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Enable the MCP Server
    |--------------------------------------------------------------------------
    |
    | When enabled, PulseBoard exposes a Model Context Protocol server over
    | streamable HTTP at /mcp so AI agents (Claude Code, Claude Desktop, ...)
    | can read and work boards. Requests authenticate with the same Sanctum
    | personal access tokens as the REST API, or with OAuth (see below).
    | See docs/mcp-server.md.
    |
    | Routes are registered at boot, so under Octane a change requires a
    | worker reload (php artisan octane:reload).
    |
    */
    'enabled' => (bool) env('MCP_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | OAuth Sign-in
    |--------------------------------------------------------------------------
    |
    | Lets remote MCP clients that cannot send a custom Authorization header
    | (Claude.ai and Claude Desktop connectors) sign in with OAuth 2.1:
    | dynamic client registration, authorization code + PKCE, and a consent
    | screen where the user picks read, write or manage access. Backed by
    | Laravel Passport; Sanctum tokens keep working either way.
    |
    | Off by default: turning it on opens public endpoints (anyone can
    | register an OAuth client) and needs Passport signing keys
    | (php artisan passport:keys, or PASSPORT_PRIVATE_KEY/PUBLIC_KEY).
    | Allowed redirect domains live in config/mcp.php (MCP_REDIRECT_DOMAINS).
    |
    | Token lifetimes: access tokens are short-lived and refreshed by the
    | client; a connection that is not used for refresh_token_ttl days has
    | to sign in again.
    |
    */
    'oauth' => [
        'enabled' => (bool) env('MCP_OAUTH_ENABLED', false),

        // Minutes.
        'access_token_ttl' => (int) env('MCP_OAUTH_ACCESS_TOKEN_TTL', 60),

        // Days.
        'refresh_token_ttl' => (int) env('MCP_OAUTH_REFRESH_TOKEN_TTL', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | Rate Limit
    |--------------------------------------------------------------------------
    |
    | Maximum MCP requests per minute per user. Agents tend to make bursts
    | of small calls, so this is separate from (and higher than) the REST
    | API limit.
    |
    */
    'rate_limit' => (int) env('MCP_RATE_LIMIT', 120),

    /*
    |--------------------------------------------------------------------------
    | List Limits
    |--------------------------------------------------------------------------
    |
    | Default and maximum number of items returned by list tools.
    |
    */
    'default_limit' => 50,

    'max_limit' => 200,
];
