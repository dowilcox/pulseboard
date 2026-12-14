<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * When a user last approved an OAuth client on the MCP consent screen
 * (OAuthApproveController). mcp:prune-oauth-clients deletes dynamically
 * registered clients that nobody approved, so open registration cannot grow
 * the table without bound.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('oauth_clients', function (Blueprint $table) {
            $table->timestamp('last_authorized_at')->nullable()->after('revoked');
        });

        // Clients that were already used before this column existed.
        DB::table('oauth_clients')
            ->where(fn ($query) => $query
                ->whereIn('id', DB::table('oauth_access_tokens')->select('client_id'))
                ->orWhereIn('id', DB::table('oauth_auth_codes')->select('client_id')))
            ->update(['last_authorized_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('oauth_clients', function (Blueprint $table) {
            $table->dropColumn('last_authorized_at');
        });
    }
};
