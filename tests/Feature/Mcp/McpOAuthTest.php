<?php

namespace Tests\Feature\Mcp;

use App\Models\Board;
use App\Models\Column;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Support\UniqueSlug;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use Tests\Feature\Mcp\Concerns\InteractsWithMcp;
use Tests\TestCase;

/**
 * OAuth 2.1 sign-in for MCP clients (Claude.ai, Claude Desktop): metadata,
 * dynamic client registration, authorization code + PKCE with the consent
 * screen, and Passport tokens on /mcp next to Sanctum tokens.
 *
 * The first group of tests is the Sanctum/Passport coexistence spike: both
 * token types authenticate on /mcp, tokenCan() means the same for both,
 * and Sanctum tokens keep working on /mcp and the REST API.
 */
class McpOAuthTest extends TestCase
{
    use InteractsWithMcp;
    use RefreshDatabase;

    private const PROTOCOL = '2025-06-18';

    private const REDIRECT = 'https://claude.ai/api/mcp/auth_callback';

    /** @var array{private: string, public: string}|null */
    private static ?array $keys = null;

    protected function setUp(): void
    {
        // Routes are registered at boot from config, so the flag has to be
        // in the environment before the application is created.
        $this->setOAuthEnv('true');

        parent::setUp();

        self::$keys ??= $this->generateKeys();
        config([
            'passport.private_key' => self::$keys['private'],
            'passport.public_key' => self::$keys['public'],
        ]);
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        $this->setOAuthEnv(null);
    }

    private function setOAuthEnv(?string $value): void
    {
        if ($value === null) {
            unset($_ENV['MCP_OAUTH_ENABLED'], $_SERVER['MCP_OAUTH_ENABLED']);
            putenv('MCP_OAUTH_ENABLED');

            return;
        }

        $_ENV['MCP_OAUTH_ENABLED'] = $_SERVER['MCP_OAUTH_ENABLED'] = $value;
        putenv("MCP_OAUTH_ENABLED={$value}");
    }

    /**
     * @return array{private: string, public: string}
     */
    private function generateKeys(): array
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $private);

        return ['private' => $private, 'public' => openssl_pkey_get_details($key)['key']];
    }

    // ---------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------

    /**
     * Start every request as a fresh client: no session user, no guard state
     * left over from earlier requests in the same test.
     */
    private function asFreshClient(): static
    {
        // Each request is a new client: no cached guards, session or headers,
        // and the default guard back on web (auth middleware's shouldUse()
        // changes it; Octane resets config between requests).
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        $this->flushSession();
        $this->flushHeaders();

        // Route controllers are cached on the route; Octane flushes them after
        // every request (ApplicationGateway), the test client does not.
        foreach ($this->app['router']->getRoutes() as $route) {
            $route->flushController();
        }

        return $this;
    }

    private function rpc(?string $token, string $method, array $params = []): TestResponse
    {
        $headers = [
            'Accept' => 'application/json, text/event-stream',
            'MCP-Protocol-Version' => self::PROTOCOL,
        ];

        if ($token !== null) {
            $headers['Authorization'] = "Bearer {$token}";
        }

        return $this->asFreshClient()->withHeaders($headers)->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => $method,
            'params' => (object) $params,
        ]);
    }

    private function httpTool(?string $token, string $name, array $arguments = []): TestResponse
    {
        return $this->rpc($token, 'tools/call', ['name' => $name, 'arguments' => (object) $arguments]);
    }

    private function toolPayload(TestResponse $response): array
    {
        $response->assertOk()->assertJsonPath('result.isError', false);

        return json_decode($response->json('result.content.0.text'), true, flags: JSON_THROW_ON_ERROR);
    }

    private function register(string $redirect = self::REDIRECT, string $name = 'Claude'): array
    {
        return $this->asFreshClient()
            ->postJson('/oauth/register', ['client_name' => $name, 'redirect_uris' => [$redirect]])
            ->assertCreated()
            ->json();
    }

    /**
     * @return array{verifier: string, challenge: string}
     */
    private function pkce(): array
    {
        $verifier = Str::random(64);

        return [
            'verifier' => $verifier,
            'challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
        ];
    }

    private function authorizeUrl(string $clientId, string $challenge, array $overrides = []): string
    {
        return '/oauth/authorize?'.http_build_query([
            'response_type' => 'code',
            'client_id' => $clientId,
            'redirect_uri' => self::REDIRECT,
            'scope' => 'mcp:use',
            'state' => 'state-123',
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
            'resource' => url('/mcp'),
            ...$overrides,
        ]);
    }

    /**
     * Run the whole sign-in as Claude.ai would: register, authorize (signed
     * in, consent), exchange the code. Returns the token response.
     */
    private function connect(User $user, string $access = 'read'): array
    {
        $client = $this->register();
        $pkce = $this->pkce();

        $this->asFreshClient()->actingAs($user)
            ->get($this->authorizeUrl($client['client_id'], $pkce['challenge']))
            ->assertOk();

        $approve = $this->actingAs($user)->post('/oauth/authorize', [
            'auth_token' => session('authToken'),
            'access' => $access,
        ]);

        $code = $this->codeFrom($approve);

        $token = $this->asFreshClient()->post('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $client['client_id'],
            'redirect_uri' => self::REDIRECT,
            'code_verifier' => $pkce['verifier'],
            'code' => $code,
        ]);

        $token->assertOk()->assertJsonStructure(['access_token', 'refresh_token', 'expires_in', 'token_type']);

        return [...$token->json(), 'client_id' => $client['client_id']];
    }

    private function codeFrom(TestResponse $approve): string
    {
        $approve->assertRedirect();
        $location = (string) $approve->headers->get('Location');
        $this->assertStringStartsWith(self::REDIRECT.'?', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('state-123', $query['state'] ?? null);
        $this->assertNotEmpty($query['code'] ?? null);

        return $query['code'];
    }

    private function boardFor(User $user): Board
    {
        $team = Team::factory()->create(['slug' => 'acme']);
        $board = Board::factory()->create(['team_id' => $team->id, 'slug' => 'roadmap']);
        Column::factory()->create(['board_id' => $board->id, 'sort_order' => 0]);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $user->id, 'role' => 'member']);

        return $board;
    }

    // ---------------------------------------------------------------------
    // Spike: Sanctum and Passport side by side
    // ---------------------------------------------------------------------

    public function test_only_a_manage_connection_lists_manage_tools(): void
    {
        $user = User::factory()->create();

        $listed = function (string $access) use ($user): array {
            $token = $this->connect($user, $access)['access_token'];

            return collect($this->rpc($token, 'tools/list')->assertOk()->json('result.tools'))
                ->pluck('name')
                ->all();
        };

        $this->assertNotContains('create_board', $listed('write'));

        $manage = $listed('manage');
        $this->assertContains('create_board', $manage);
        $this->assertContains('create_task', $manage);
    }

    public function test_sanctum_and_oauth_tokens_both_authenticate_on_mcp(): void
    {
        $user = $this->memberOf(Team::factory()->create());
        $sanctum = $user->createToken('cli', ['read'])->plainTextToken;
        $oauth = $this->connect($user, 'read')['access_token'];

        $viaSanctum = $this->toolPayload($this->httpTool($sanctum, 'whoami'));
        $viaOAuth = $this->toolPayload($this->httpTool($oauth, 'whoami'));

        $this->assertSame($user->id, $viaSanctum['user']['id'] ?? $viaSanctum['id'] ?? null);
        $this->assertSame($user->id, $viaOAuth['user']['id'] ?? $viaOAuth['id'] ?? null);
    }

    public function test_token_can_means_the_same_for_both_token_types(): void
    {
        $user = $this->memberOf(Team::factory()->create());

        $cases = [
            'sanctum read' => [$user->createToken('r', ['read'])->plainTextToken, ['read' => true, 'write' => false, 'manage' => false]],
            'sanctum write' => [$user->createToken('w', ['read', 'write'])->plainTextToken, ['read' => true, 'write' => true, 'manage' => false]],
            'sanctum manage' => [$user->createToken('m', ['read', 'write', 'manage'])->plainTextToken, ['read' => true, 'write' => true, 'manage' => true]],
            'oauth read' => [$this->connect($user, 'read')['access_token'], ['read' => true, 'write' => false, 'manage' => false]],
            'oauth write' => [$this->connect($user, 'write')['access_token'], ['read' => true, 'write' => true, 'manage' => false]],
            'oauth manage' => [$this->connect($user, 'manage')['access_token'], ['read' => true, 'write' => true, 'manage' => true]],
        ];

        foreach ($cases as $label => [$token, $expected]) {
            $this->rpc($token, 'tools/list')->assertOk();
            $authed = $this->app['auth']->user();

            $this->assertNotNull($authed, $label);
            foreach ($expected as $ability => $can) {
                $this->assertSame($can, $authed->tokenCan($ability), "{$label}: tokenCan('{$ability}')");
            }
        }
    }

    public function test_whoami_reports_oauth_scopes_as_abilities(): void
    {
        $user = $this->memberOf(Team::factory()->create());
        $token = $this->connect($user, 'write')['access_token'];

        $payload = $this->toolPayload($this->httpTool($token, 'whoami'));
        $json = json_encode($payload);

        $this->assertStringContainsString('"write"', $json);
        $this->assertStringContainsString('"can_write":true', $json);
    }

    public function test_sanctum_tokens_keep_working_on_mcp_and_the_rest_api(): void
    {
        $user = $this->memberOf(Team::factory()->create());
        $token = $user->createToken('cli', ['read'])->plainTextToken;

        $this->rpc($token, 'tools/list')->assertOk();
        $this->asFreshClient()->withToken($token)->getJson('/api/v1/me')->assertOk();
    }

    public function test_oauth_tokens_are_not_accepted_by_the_rest_api(): void
    {
        $user = $this->memberOf(Team::factory()->create());
        $token = $this->connect($user, 'manage')['access_token'];

        $this->asFreshClient()->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    }

    // ---------------------------------------------------------------------
    // Discovery and registration
    // ---------------------------------------------------------------------

    public function test_unauthenticated_mcp_requests_point_to_the_resource_metadata(): void
    {
        $response = $this->rpc(null, 'tools/list')->assertUnauthorized();

        $this->assertSame(
            'Bearer realm="mcp", resource_metadata="'.url('/.well-known/oauth-protected-resource/mcp').'"',
            $response->headers->get('WWW-Authenticate'),
        );
    }

    public function test_metadata_endpoints(): void
    {
        $this->getJson('/.well-known/oauth-protected-resource/mcp')
            ->assertOk()
            ->assertJsonPath('resource', url('/mcp'))
            ->assertJsonPath('authorization_servers.0', url('/'));

        $this->getJson('/.well-known/oauth-authorization-server')
            ->assertOk()
            ->assertJsonPath('issuer', url('/'))
            ->assertJsonPath('authorization_endpoint', url('/oauth/authorize'))
            ->assertJsonPath('token_endpoint', url('/oauth/token'))
            ->assertJsonPath('registration_endpoint', url('/oauth/register'))
            ->assertJsonPath('code_challenge_methods_supported', ['S256']);
    }

    public function test_dynamic_registration_creates_a_public_client(): void
    {
        $response = $this->register();

        $this->assertSame('none', $response['token_endpoint_auth_method']);
        $this->assertSame([self::REDIRECT], $response['redirect_uris']);

        $client = Client::findOrFail($response['client_id']);
        $this->assertSame('Claude', $client->name);
        $this->assertFalse($client->confidential());
        $this->assertSame(['authorization_code', 'refresh_token'], $client->grant_types);
    }

    public function test_registration_accepts_loopback_redirects(): void
    {
        $this->register('http://localhost:6274/oauth/callback');
        $this->register('http://127.0.0.1:33418/callback');
    }

    public function test_registration_rejects_redirect_domains_that_are_not_allowed(): void
    {
        $this->postJson('/oauth/register', ['client_name' => 'Evil', 'redirect_uris' => ['https://evil.example/callback']])
            ->assertStatus(400)
            ->assertJsonPath('error', 'invalid_redirect_uri');

        $this->postJson('/oauth/register', ['client_name' => 'Evil', 'redirect_uris' => ['https://claude.ai.evil.example/callback']])
            ->assertStatus(400);

        $this->assertSame(0, Client::count());
    }

    // ---------------------------------------------------------------------
    // Authorization and consent
    // ---------------------------------------------------------------------

    public function test_authorize_sends_guests_to_the_login_page_and_back(): void
    {
        $client = $this->register();
        $url = $this->authorizeUrl($client['client_id'], $this->pkce()['challenge']);

        $this->get($url)->assertRedirect(route('login'));

        $intended = (string) session('url.intended');
        $this->assertStringStartsWith(url('/oauth/authorize').'?', $intended);
        $this->assertStringContainsString('client_id='.$client['client_id'], $intended);
    }

    public function test_consent_screen(): void
    {
        $user = $this->memberOf(Team::factory()->create());
        $client = $this->register();

        $this->actingAs($user)
            ->get($this->authorizeUrl($client['client_id'], $this->pkce()['challenge']))
            ->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('OAuth/Authorize')
                ->where('client.name', 'Claude')
                ->where('client.redirect_host', 'claude.ai')
                ->where('levels', ['read', 'write', 'manage'])
                ->where('requestedLevel', 'read')
                ->where('authToken', session('authToken'))
            );
    }

    public function test_consent_is_asked_again_when_reconnecting(): void
    {
        $user = $this->memberOf(Team::factory()->create());
        $first = $this->connect($user, 'write');

        $this->asFreshClient()->actingAs($user)
            ->get($this->authorizeUrl($first['client_id'], $this->pkce()['challenge']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('OAuth/Authorize'));
    }

    public function test_pkce_is_required(): void
    {
        $user = $this->memberOf(Team::factory()->create());
        $client = $this->register();

        $this->actingAs($user)
            ->get($this->authorizeUrl($client['client_id'], '', ['code_challenge' => null, 'code_challenge_method' => null]))
            ->assertStatus(400);
    }

    public function test_the_code_cannot_be_exchanged_without_the_verifier(): void
    {
        $user = $this->memberOf(Team::factory()->create());
        $client = $this->register();
        $pkce = $this->pkce();

        $this->actingAs($user)->get($this->authorizeUrl($client['client_id'], $pkce['challenge']))->assertOk();
        $code = $this->codeFrom($this->actingAs($user)->post('/oauth/authorize', [
            'auth_token' => session('authToken'),
            'access' => 'write',
        ]));

        $this->asFreshClient()->post('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $client['client_id'],
            'redirect_uri' => self::REDIRECT,
            'code_verifier' => Str::random(64),
            'code' => $code,
        ])->assertStatus(400);
    }

    public function test_approval_needs_a_valid_access_level(): void
    {
        $user = $this->memberOf(Team::factory()->create());
        $client = $this->register();

        $this->actingAs($user)->get($this->authorizeUrl($client['client_id'], $this->pkce()['challenge']))->assertOk();

        $this->actingAs($user)->post('/oauth/authorize', [
            'auth_token' => session('authToken'),
            'access' => 'admin',
        ])->assertSessionHasErrors('access');
    }

    public function test_denying_redirects_back_with_access_denied(): void
    {
        $user = $this->memberOf(Team::factory()->create());
        $client = $this->register();

        $this->actingAs($user)->get($this->authorizeUrl($client['client_id'], $this->pkce()['challenge']))->assertOk();

        $response = $this->actingAs($user)->delete('/oauth/authorize', ['auth_token' => session('authToken')]);

        $response->assertRedirect();
        $this->assertStringStartsWith(self::REDIRECT.'?', (string) $response->headers->get('Location'));
        $this->assertStringContainsString('error=access_denied', (string) $response->headers->get('Location'));
        $this->assertSame(0, $user->oauthAccessTokens()->count());
    }

    public function test_the_chosen_access_level_sets_the_token_scopes(): void
    {
        $user = $this->memberOf(Team::factory()->create());

        $this->connect($user, 'read');
        $this->connect($user, 'manage');

        $this->assertEqualsCanonicalizing(
            [['mcp:use', 'read'], ['mcp:use', 'read', 'write', 'manage']],
            $user->oauthAccessTokens()->get()->pluck('scopes')->all(),
        );
    }

    // ---------------------------------------------------------------------
    // Using the token
    // ---------------------------------------------------------------------

    public function test_read_access_cannot_call_write_tools(): void
    {
        $user = User::factory()->create();
        $board = $this->boardFor($user);
        $token = $this->connect($user, 'read')['access_token'];

        $this->toolPayload($this->httpTool($token, 'list_boards'));

        $response = $this->httpTool($token, 'create_task', ['board' => $board->id, 'title' => 'Nope']);
        $response->assertOk()->assertJsonPath('result.isError', true);
        $this->assertStringContainsString('"write" ability', $response->json('result.content.0.text'));
        $this->assertDatabaseMissing('tasks', ['title' => 'Nope']);
    }

    public function test_write_access_can_call_write_tools(): void
    {
        $user = User::factory()->create();
        $board = $this->boardFor($user);
        $token = $this->connect($user, 'write')['access_token'];

        $this->toolPayload($this->httpTool($token, 'create_task', ['board' => $board->id, 'title' => 'Via OAuth']));

        $this->assertDatabaseHas('tasks', ['title' => 'Via OAuth', 'created_by' => $user->id]);
    }

    public function test_refreshing_keeps_the_access_level(): void
    {
        $user = User::factory()->create();
        $board = $this->boardFor($user);
        $connection = $this->connect($user, 'write');

        $refreshed = $this->asFreshClient()->post('/oauth/token', [
            'grant_type' => 'refresh_token',
            'client_id' => $connection['client_id'],
            'refresh_token' => $connection['refresh_token'],
        ])->assertOk()->json();

        $this->toolPayload($this->httpTool($refreshed['access_token'], 'create_task', ['board' => $board->id, 'title' => 'After refresh']));
        $this->assertDatabaseHas('tasks', ['title' => 'After refresh']);
    }

    public function test_access_tokens_are_short_lived(): void
    {
        $user = $this->memberOf(Team::factory()->create());

        $this->assertSame(60 * 60, $this->connect($user)['expires_in']);
    }

    public function test_deactivated_users_are_rejected_and_their_oauth_tokens_revoked(): void
    {
        $user = $this->memberOf(Team::factory()->create());
        $token = $this->connect($user)['access_token'];

        $user->update(['deactivated_at' => now()]);

        $this->assertSame(0, $user->oauthAccessTokens()->where('revoked', false)->count());
        $this->rpc($token, 'tools/list')->assertUnauthorized();
    }

    // ---------------------------------------------------------------------
    // Profile → connected apps
    // ---------------------------------------------------------------------

    public function test_profile_lists_connected_apps(): void
    {
        $user = $this->memberOf(Team::factory()->create());
        $connection = $this->connect($user, 'write');
        $other = $this->memberOf(Team::factory()->create());
        $this->connect($other, 'read');

        $this->asFreshClient()->actingAs($user)
            ->getJson(route('profile.oauth-apps.index'))
            ->assertOk()
            ->assertJsonPath('enabled', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $connection['client_id'])
            ->assertJsonPath('data.0.name', 'Claude')
            ->assertJsonPath('data.0.access', 'write');
    }

    public function test_revoking_a_connected_app_cuts_it_off(): void
    {
        $user = $this->memberOf(Team::factory()->create());
        $connection = $this->connect($user, 'write');
        $this->rpc($connection['access_token'], 'tools/list')->assertOk();

        $this->asFreshClient()->actingAs($user)
            ->delete(route('profile.oauth-apps.destroy', $connection['client_id']))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->rpc($connection['access_token'], 'tools/list')->assertUnauthorized();
        $this->asFreshClient()->post('/oauth/token', [
            'grant_type' => 'refresh_token',
            'client_id' => $connection['client_id'],
            'refresh_token' => $connection['refresh_token'],
        ])->assertStatus(400);

        $this->asFreshClient()->actingAs($user)
            ->getJson(route('profile.oauth-apps.index'))
            ->assertJsonCount(0, 'data');
    }

    public function test_users_cannot_revoke_other_users_apps(): void
    {
        $owner = $this->memberOf(Team::factory()->create());
        $connection = $this->connect($owner);
        $intruder = $this->memberOf(Team::factory()->create());

        $this->asFreshClient()->actingAs($intruder)
            ->delete(route('profile.oauth-apps.destroy', $connection['client_id']))
            ->assertNotFound();

        $this->rpc($connection['access_token'], 'tools/list')->assertOk();
    }

    // ---------------------------------------------------------------------
    // Pruning unapproved clients
    // ---------------------------------------------------------------------

    public function test_unapproved_registrations_are_pruned_after_a_day(): void
    {
        $client = $this->register();

        $this->artisan('mcp:prune-oauth-clients')->assertSuccessful();
        $this->assertNotNull(Client::find($client['client_id']), 'A fresh registration is kept.');

        $this->travel(25)->hours();

        $this->artisan('mcp:prune-oauth-clients')->assertSuccessful();
        $this->assertNull(Client::find($client['client_id']));
    }

    public function test_approved_clients_are_kept(): void
    {
        $user = User::factory()->create();
        $connection = $this->connect($user, 'write');

        $this->assertNotNull(Client::findOrFail($connection['client_id'])->last_authorized_at);

        // Even after its tokens are gone (revoked and purged), a client a user
        // approved stays registered.
        $user->revokeOAuthAccess();
        $this->artisan('passport:purge', ['--revoked' => true])->assertSuccessful();
        $this->travel(25)->hours();

        $this->artisan('mcp:prune-oauth-clients')->assertSuccessful();
        $this->assertNotNull(Client::find($connection['client_id']));
    }

    public function test_prune_leaves_confidential_and_owned_clients_alone(): void
    {
        $user = User::factory()->create();

        $confidential = Client::forceCreate([
            'name' => 'Operator client',
            'secret' => 'secret',
            'redirect_uris' => [self::REDIRECT],
            'grant_types' => ['authorization_code', 'refresh_token'],
            'revoked' => false,
        ]);

        $owned = Client::forceCreate([
            'owner_type' => $user->getMorphClass(),
            'owner_id' => $user->id,
            'name' => 'Owned client',
            'redirect_uris' => [self::REDIRECT],
            'grant_types' => ['authorization_code', 'refresh_token'],
            'revoked' => false,
        ]);

        $this->travel(25)->hours();
        $this->artisan('mcp:prune-oauth-clients')->assertSuccessful();

        $this->assertNotNull(Client::find($confidential->id));
        $this->assertNotNull(Client::find($owned->id));
    }

    public function test_prune_runs_daily(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($event) => str_contains((string) $event->command, 'mcp:prune-oauth-clients'));

        $this->assertCount(1, $events);
        $this->assertSame('0 0 * * *', $events->first()->expression);
    }

    // ---------------------------------------------------------------------
    // Routing
    // ---------------------------------------------------------------------

    public function test_oauth_paths_are_reserved_team_slugs(): void
    {
        foreach (['oauth', '.well-known'] as $segment) {
            $this->assertContains($segment, UniqueSlug::RESERVED_TEAM_SLUGS);
        }

        $this->assertNotSame('oauth', UniqueSlug::forTeam('OAuth'));
    }

    public function test_passports_own_routes_are_not_registered(): void
    {
        foreach (['passport.token.refresh', 'passport.device', 'passport.clients.index', 'passport.personal.tokens.index'] as $name) {
            $this->assertFalse($this->app['router']->has($name), "Route [{$name}] should not exist.");
        }

        $this->assertTrue(Passport::$registersRoutes === false);
    }
}
