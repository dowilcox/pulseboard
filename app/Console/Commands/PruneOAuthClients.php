<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;

/**
 * Deletes OAuth clients that registered themselves for MCP sign-in
 * (POST /oauth/register, open to anyone while MCP_OAUTH_ENABLED is on) but
 * that no user ever approved on the consent screen. Without this, open
 * registration could grow the oauth_clients table without bound;
 * passport:purge only removes tokens and codes, never clients.
 *
 * Only public clients without an owner are considered, which is what dynamic
 * registration creates. A public client an operator made with
 * `passport:client --public` and never used is pruned too.
 */
class PruneOAuthClients extends Command
{
    protected $signature = 'mcp:prune-oauth-clients
        {--hours=24 : Keep unapproved clients registered within this many hours}';

    protected $description = 'Delete dynamically registered MCP OAuth clients that no user approved';

    public function handle(): int
    {
        $hours = max(1, (int) $this->option('hours'));

        $deleted = Passport::clientModel()::query()
            ->whereNull('owner_id')
            ->whereNull('secret')
            ->whereNull('last_authorized_at')
            ->where('created_at', '<', now()->subHours($hours))
            ->whereNotIn('id', DB::table('oauth_access_tokens')->whereNotNull('client_id')->select('client_id'))
            ->whereNotIn('id', DB::table('oauth_auth_codes')->whereNotNull('client_id')->select('client_id'))
            ->delete();

        $this->info("Deleted {$deleted} unapproved OAuth client(s).");

        return self::SUCCESS;
    }
}
