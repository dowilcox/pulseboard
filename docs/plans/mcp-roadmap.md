# MCP server roadmap

When this plan was written, PulseBoard's MCP server (since v0.7.0) had 23 tools and one prompt at `/mcp`, authenticated with Sanctum bearer tokens, and agents still leaned on the `pulseboard-api` skill, which drives the REST API directly. This document was the plan to close those gaps so the MCP server became the primary agent interface and the skill could be retired. All four phases are done; see [MCP server](../mcp-server.md) for the current state.

|              |                                                                                                |
| ------------ | ---------------------------------------------------------------------------------------------- |
| **Status**   | Done: phases 1 (OAuth sign-in), 2 (tool coverage), 3 (protocol features) and 4 (skill retired) |
| **Surveyed** | 2026-12-14, against `laravel/mcp` 1.3.0                                                        |
| **Effort**   | Phase 1 is the bulk of the risk; phases 2 and 3 are mostly mechanical tool work                |
| **Risk**     | Passport and Sanctum coexisting on `User` and on the `/mcp` route (see Phase 1)                |

## Gaps

1. **Auth.** _(Solved in Phase 1.)_ Bearer tokens only. That works in Claude Code (`--header`), but Claude.ai and Claude Desktop remote connectors authenticate with OAuth and cannot send a custom `Authorization` header, so the docs point people at the `mcp-remote` bridge.
2. **Coverage.** _(Solved in Phase 2.)_ The skill covers about 80 REST endpoints; the MCP server has 23 tools. The whole `manage` tier (teams, members, boards, columns, labels, custom fields) is missing, and so are many content operations.
3. **Protocol features.** _(Solved in Phase 3.)_ No resources, no structured tool output, and only one prompt.

## Phase 1: OAuth 2.1

This is the change that turns "bearer-token server" into a server any MCP client can connect to.

- Add Laravel Passport (`docker compose exec app composer require laravel/passport`) and register `Mcp::oauthRoutes()`. That provides protected-resource and authorization-server metadata, RFC 7591 dynamic client registration (`POST /oauth/register`, public clients, `token_endpoint_auth_method: none`) and the authorization-code + PKCE flow that Claude.ai and Claude Desktop expect.
- **Spike first: Passport and Sanctum together.** Both packages ship a `HasApiTokens` trait for `User` with overlapping methods (`tokens()`, `tokenCan()`, `withAccessToken()`), and `/mcp` must keep accepting existing Sanctum tokens alongside Passport tokens (multi-guard auth). Prove this works, in tests, before building anything else.
    - **Fallback** if the spike gets messy: a small custom OAuth authorization server (registration, authorize, token endpoints, PKCE) that mints scoped Sanctum personal access tokens, so only one token system exists.
- **Consent screen:** a new Inertia page where the user approves the client and picks `read`, `write` or `manage` access. Map the choice to token scopes/abilities so `PulseBoardTool::ensureTokenAbility()` works unchanged for both token types.
- The authorize endpoint sits behind the normal `web` + `auth` middleware, so SAML and OIDC users go through SSO login before consenting. No password grant.
- **Profile → API tokens:** list connected OAuth apps with a revoke action next to personal access tokens.
- **Config:** `mcp.redirect_domains` (claude.ai plus localhost for development) and an `MCP_OAUTH_ENABLED` flag so self-hosters can stay on bearer tokens only.
- Remember `UniqueSlug`: any new top-level path (for example `oauth`, `.well-known`) must be a reserved team slug, like `mcp` already is.

### Outcome (2026-12-14)

**Approach: Laravel Passport next to Sanctum, not the custom fallback.** The spike showed the coexistence problem is narrow and solvable without touching either package:

- The two `HasApiTokens` traits can't both be used on `User`: both declare `$accessToken` with different definitions, which is a fatal trait conflict that `insteadof` can't resolve. Passport 13's `OAuthenticatable` contract can't be implemented either, because it types `tokens(): HasMany`, `createToken(): PersonalAccessTokenResult` and `withAccessToken(?ScopeAuthorizable)` for Passport only, while the app relies on Sanctum's `tokens()` and `createToken()` everywhere.
- Neither is needed. Passport references `OAuthenticatable` only in docblocks; at runtime its token guard calls `withAccessToken()`, and tools call `currentAccessToken()` and `tokenCan()`. Sanctum's untyped versions of those accept Passport's `AccessToken` as well, and `tokenCan()` delegates to the token's own `can()`, which checks abilities for Sanctum and scopes for Passport. So `User` keeps only Sanctum's trait and gains `oauthAccessTokens()` and `revokeOAuthAccess()`.
- `/mcp` uses `auth:sanctum,passport` (Sanctum first, so existing tokens behave exactly as before). The REST API stays `auth:sanctum`.
- OAuth scopes reuse the ability names (`read`, `write`, `manage`, plus laravel/mcp's `mcp:use`), so `PulseBoardTool::ensureTokenAbility()` needed no logic change. A Passport token model subclass exposes the scopes as `abilities`, so `whoami` reports them like a Sanctum token's.
- `McpOAuthTest` proves it: both token types on `/mcp`, `tokenCan()` agreeing for read/write/manage across both, Sanctum tokens still working on `/mcp` and `/api/v1`, and Passport tokens refused by `/api/v1`.

The fallback (own OAuth server minting Sanctum tokens) would have avoided a second token system, but meant writing and maintaining PKCE, code storage, refresh rotation and registration ourselves. Passport plus `Mcp::oauthRoutes()` gives all of that maintained upstream, at the cost of four tables and a signing key pair.

**What was built:**

- `MCP_OAUTH_ENABLED` (default `false`: it opens public registration endpoints, needs signing keys and is only useful on an internet-facing instance) and `MCP_REDIRECT_DOMAINS` (`mcp.redirect_domains`, default `https://claude.ai,http://localhost`). Token lifetimes: 60-minute access tokens, 30-day refresh tokens, both configurable.
- Passport's own routes are off (`Passport::ignoreRoutes()`); `routes/ai.php` registers only the authorization code flow: `GET/POST/DELETE /oauth/authorize` behind `web` + `auth` (so SSO users sign in through SSO) and `POST /oauth/token`, plus `Mcp::oauthRoutes()` for metadata and `POST /oauth/register`. No password, implicit or device grants, no Passport personal access tokens.
- Consent screen (`Pages/OAuth/Authorize.tsx`): read / write / manage, shown on every sign-in. A custom approve controller replaces the requested scopes with the chosen level.
- Profile → API tokens → Connected apps, with Disconnect. Deactivating or deleting a user revokes their OAuth tokens.
- `oauth` and `.well-known` are reserved team slugs. Rate limits on registration (10/min per IP) and the token endpoint. The Docker entrypoint creates the Passport keys in `storage/` when OAuth is on; `passport:purge` runs daily.

**Follow-ups:**

- Manual check with a real Claude.ai connector against a public HTTPS test server (local can't be reached by Claude.ai).
- SAML sign-in from the authorize page probably loses the "intended" URL: the IdP posts to the ACS cross-site, so the `SameSite=Lax` session cookie isn't sent and the user lands on the dashboard. Clicking Connect in Claude again then works, because the user is signed in. Not tested; fixing it means carrying the intended URL through `RelayState`. OIDC keeps it (callback is a top-level GET).
- Registered clients are never pruned. `passport:purge` cleans tokens, not clients; a scheduled prune of clients with no tokens after a day would keep `oauth_clients` small.
- `.env.example` doesn't list the new variables yet (README and `docs/mcp-server.md` do).
- Phase 2 hides `manage` tools from tokens without `manage` via `tokenCan('manage')`, which works for OAuth tokens too: the consent screen's "Read, write and manage" level grants it. Profile → API tokens can create manage tokens as well.

## Phase 2: Tool coverage parity

**Status: done.** The server has 63 tools: 16 read, 30 write and 17 manage. The manage tools extend `ManageTool`, whose `shouldRegister()` (supported by `laravel/mcp` 1.3) hides them from tokens without the `manage` ability, in both `tools/list` and `tools/call`. The tool tables are in [MCP server](../mcp-server.md#tools).

Label management, setting a task's GitLab project, removing GitLab refs and Figma links, board templates and clearing notifications used to be written inline in the web and REST controllers. They were moved into Actions (`CreateLabel`, `UpdateLabel`, `DeleteLabel`, `SetTaskGitlabProject`, `RemoveTaskGitlabRef`, `UnlinkFigmaFile`, `CreateBoardTemplate`, `CreateBoardTemplateFromBoard`, `DeleteBoardTemplate`, `ClearNotifications`) that both controllers and the MCP tools call, with no change in behavior.

**Deliberately left out of MCP:** deleting teams and boards, API token management, and CSV export.

Every tool extends `PulseBoardTool`, resolves models through `ResolvesModels` (scoped to the user's teams), calls an existing Action, and relies on the same policies as the web UI and REST API.

**Reads**

- Team dashboard stats
- Task templates and board templates
- Task attachments (list, download)
- GitLab refs and Figma links on a task

**Writes** (`$ability = 'write'`)

- Watch / unwatch a task (idempotent)
- Edit and delete comments
- Create a task from a task template; save a task as a template
- Create and delete task templates and board templates (including from a board)
- Clear all notifications
- GitLab: set project, create branch, create merge request, remove ref (useful for coding agents: "start work on #42")
- Figma: add and remove links
- Attachments: upload as base64 with a size cap, and delete. **No upload from URL**, so the server never fetches agent-supplied URLs (SSRF).

**Manage tier** (new, `$ability = 'manage'`)

- Team: update name and description
- Boards: create, update, archive, create from template
- Columns: create, update, reorder, delete (with target column for task migration)
- Custom fields: create, update, reorder, delete
- Labels: create, update, delete
- Members: search, add, change role, remove
- Destructive tools get `#[IsDestructive]` and require `confirm: true`, like `delete_task`. Team and board deletion should probably stay out of MCP entirely.

**Keep the tool list lean.** Hide `manage` tools from tokens without the `manage` ability so ordinary agents don't pay the context cost. Check whether `laravel/mcp` 1.3 supports conditional registration (`shouldRegister()`); otherwise filter in `PulseBoardServer`.

## Phase 3: Protocol features

- **Structured output:** `outputSchema()` + `Response::structured()` on the core read tools (`get_board`, `get_task`, `list_tasks`, `my_tasks`).
- **Resources:** boards and tasks as readable resources, for example `pulseboard://{team}/{board}` and `pulseboard://{team}/{board}#{n}`.
- **Prompts:** one or two more alongside `board_standup`, such as backlog triage or "what's due this week".

### Outcome (2026-12-14)

**Status: done.** Details for users are in [MCP server](../mcp-server.md#structured-output) (structured output, resources, prompts).

- **Structured output** on nine read tools: `whoami`, `list_teams`, `list_boards`, `get_board`, `list_tasks`, `get_task`, `search_tasks`, `my_tasks`, `list_comments`. `PulseBoardTool::json()` returns `Response::structured()` whenever a tool declares an `outputSchema()`, so a tool with a schema can't answer without `structuredContent`. laravel/mcp 1.3 mirrors structured content into a text block, and the text is byte-for-byte the JSON these tools returned before. Schema fragments live in `App\Mcp\Support\OutputSchemas` next to the `Presenter` shapes. Presenter's "drop nulls" rule maps to optional properties, never `nullable`; `get_board`'s select options were the one place that sent `null` and now drop it too.
- **Left without schemas:** `download_attachment` (returns image content for images, and a tool with an output schema must always return structured content), and `get_board_activity`, `list_notifications`, `get_team_stats`, `list_templates`, `list_attachments`, `get_task_integrations` (loosely shaped activity details and stats, rarely chained). Write and manage tools keep text.
- **Resources:** templates `pulseboard://{team}/{board}` and `pulseboard://{team}/{board}/tasks/{number}` (a path segment, since a `#` fragment is never sent to the server), served as **Markdown**: they are attached as context for a model or person to read, and the structured JSON is already available from the tools. They reuse `GetBoard::present()` / `GetTask::present()` and the tools' `ResolvesModels` lookups, so access is identical. Failures are reported like laravel/mcp's own unknown-URI error (`-32602`, `Resource [uri] not found.`) through a small `resources/read` subclass, since a thrown exception would otherwise become an internal error. A custom `resources/list` adds the user's active boards; `completion/complete` fills in team, board and task number. User-written text is fenced so it can't add headings.
- **Prompts:** `triage_backlog` (unassigned, unlabelled, stale tasks with next steps; changes nothing until the user approves specific suggestions) and `due_soon` (overdue and due in N days, via `my_tasks`). Both state today's date. All three prompts complete `board` and `team`.
- **Tests:** `McpStructuredOutputTest` checks every structured tool's real output against the schema it publishes, with a strict checker that also fails on undeclared fields; `McpResourcesTest` (over HTTP) and `McpPromptsTest`. Also checked by hand against MySQL demo data with the MCP Inspector and the TypeScript SDK client, which validates `structuredContent` with Ajv: 139 calls, every demo task through `get_task`, no mismatches.

**Follow-ups:**

- laravel/mcp answers invalid-params errors with HTTP 400, so the TypeScript SDK reports a missing resource as a transport error (the JSON-RPC body is in the message) rather than a JSON-RPC error. This is library behavior and applies to unknown URIs too.
- No `resources/subscribe` or `listChanged`: boards change constantly and the server is stateless. `BoardChanged` broadcasts could drive update notifications if a stateful transport is ever added.
- Structured output for `get_board_activity` and `get_team_stats` if a client needs it; both would need looser schemas (`details` and velocity are free-form).

## Phase 4: Retire the skill and update docs

**Status: done (2026-12-14).**

- **Skill:** `~/.claude/skills/pulseboard-api` (personal, outside this repository) is now an MCP-first pointer. Its `SKILL.md` tells agents to use the `pulseboard` MCP tools whenever they are available and never curl, explains how to connect (`claude mcp add` with a bearer token for Claude Code, OAuth connectors for Claude.ai and Desktop, linking to [MCP server](../mcp-server.md)), and keeps REST only as a fallback for what MCP leaves out (deleting teams and boards, token management, CSV export) or for instances without `/mcp` (before v0.7.0, or `MCP_ENABLED=false`). Its frontmatter still triggers on the same requests but says MCP is preferred.
- **References kept as the REST fallback,** corrected against the code: Profile creates cumulative read / read and write / read, write and manage tokens; `POST /api/v1/tokens` can't exceed the calling token's abilities; rate limit 60/min (MCP: 120/min); rich text is Markdown, not HTML; the custom-field endpoints; member listings with a flat `role`; column sync with `move_tasks_to` and `delete_tasks`; `null` `sort_order` to append on move; partial `custom_fields` updates; HTML error bodies in production. They point at [REST API v1](../api.md) as the maintained version.
- **Backup** of the previous skill: `~/.claude/skills/.trash/pulseboard-api-2026-12-14/`.
- ~~Rewrite the connection section of [MCP server](../mcp-server.md): OAuth for Claude.ai and Desktop, bearer token for Claude Code, drop the `mcp-remote` workaround.~~ Done in Phase 1; the tool tables were updated in Phase 2.
- **Docs:** the README has an "AI agents (MCP)" section with the three tool tiers; [REST API v1](../api.md) opens with a note sending agents to the MCP server (and now lists Profile's manage tokens and Markdown comment bodies); the MCP line in `CLAUDE.md` names the read, write and manage tiers, OAuth, and resources and prompts.

## Testing

- **OAuth** (`McpHttpTest`): metadata endpoints, dynamic registration, authorization code + PKCE exchange, calling `/mcp` with a Passport token, scope enforcement, and existing Sanctum tokens still working.
- **Each new tool:** success path, missing token ability, policy denial, and no leakage across teams (lookups outside the user's teams report "not found").
- **Manual:** MCP Inspector (`npx @modelcontextprotocol/inspector`) against local, then a real Claude.ai connector against the test server. Claude.ai needs a public HTTPS URL, so local won't work for that check.
- Run `composer audit` before tagging the release container.

## Order of work

Phase 1 first: it is the real change, and the spike decides between Passport and the custom fallback. Phases 2 and 3 are independent of each other and can run in parallel, split by file area (new tool classes, server registration, tests). Phase 4 lands last, once the MCP server covers what the skill does.
