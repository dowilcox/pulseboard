<?php

/*
 * laravel/mcp settings. Only the keys PulseBoard sets are listed here; the
 * package's other defaults (tool search, MCP clients) are merged in by its
 * service provider.
 */
return [

    /*
    |--------------------------------------------------------------------------
    | Redirect Domains
    |--------------------------------------------------------------------------
    |
    | Domains OAuth clients may use for redirect URIs when they register
    | themselves (dynamic client registration, POST /oauth/register). Each
    | entry is a scheme and host; any path below it is allowed. Only used
    | when MCP_OAUTH_ENABLED is on.
    |
    | The default allows Claude.ai (whose connectors also serve Claude
    | Desktop) and loopback redirects (http://localhost, 127.0.0.1 and
    | [::1] on any port), which Claude Code and the MCP Inspector use.
    | Comma-separated in MCP_REDIRECT_DOMAINS. Avoid "*": registering is
    | public, so this list decides where sign-in codes can be sent.
    |
    */

    'redirect_domains' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('MCP_REDIRECT_DOMAINS', 'https://claude.ai,http://localhost')),
    ))),

    /*
    |--------------------------------------------------------------------------
    | Allowed Custom Schemes
    |--------------------------------------------------------------------------
    |
    | Private-use URI schemes (RFC 8252) that native clients such as Cursor
    | or VS Code use for redirects. None are allowed by default.
    |
    */

    'custom_schemes' => [],

    /*
    |--------------------------------------------------------------------------
    | Authorization Server
    |--------------------------------------------------------------------------
    |
    | OAuth issuer identifier (RFC 8414) shown in the metadata endpoints.
    | Null means the app's own URL.
    |
    */

    'authorization_server' => null,

];
