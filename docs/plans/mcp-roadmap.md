# MCP server roadmap

PulseBoard already ships an MCP server (since v0.7.0): 23 tools and one prompt at `/mcp`, authenticated with Sanctum bearer tokens. See [MCP server](../mcp-server.md). Agents still lean on the `pulseboard-api` skill, which drives the REST API directly, because the MCP server falls short in three ways. This document is the plan to close those gaps so the MCP server becomes the primary agent interface and the skill can be retired.

|              |                                                                                 |
| ------------ | ------------------------------------------------------------------------------- |
| **Status**   | Planned, not started                                                            |
| **Surveyed** | 2026-12-14, against `laravel/mcp` 1.3.0                                         |
| **Effort**   | Phase 1 is the bulk of the risk; phases 2 and 3 are mostly mechanical tool work |
| **Risk**     | Passport and Sanctum coexisting on `User` and on the `/mcp` route (see Phase 1) |

## Gaps

1. **Auth.** Bearer tokens only. That works in Claude Code (`--header`), but Claude.ai and Claude Desktop remote connectors authenticate with OAuth and cannot send a custom `Authorization` header, so the docs point people at the `mcp-remote` bridge.
2. **Coverage.** The skill covers about 80 REST endpoints; the MCP server has 23 tools. The whole `manage` tier (teams, members, boards, columns, labels, custom fields) is missing, and so are many content operations.
3. **Protocol features.** No resources, no structured tool output, and only one prompt.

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

## Phase 4: Retire the skill and update docs

- Reduce `~/.claude/skills/pulseboard-api` to a short pointer to the MCP server, or delete it. Its REST reference duplicates [REST API v1](../api.md).
- Rewrite the connection section of [MCP server](../mcp-server.md): OAuth for Claude.ai and Desktop, bearer token for Claude Code, drop the `mcp-remote` workaround. Update the tool table.
- Update the README and the MCP line in `CLAUDE.md`.

## Testing

- **OAuth** (`McpHttpTest`): metadata endpoints, dynamic registration, authorization code + PKCE exchange, calling `/mcp` with a Passport token, scope enforcement, and existing Sanctum tokens still working.
- **Each new tool:** success path, missing token ability, policy denial, and no leakage across teams (lookups outside the user's teams report "not found").
- **Manual:** MCP Inspector (`npx @modelcontextprotocol/inspector`) against local, then a real Claude.ai connector against the test server. Claude.ai needs a public HTTPS URL, so local won't work for that check.
- Run `composer audit` before tagging the release container.

## Order of work

Phase 1 first: it is the real change, and the spike decides between Passport and the custom fallback. Phases 2 and 3 are independent of each other and can run in parallel, split by file area (new tool classes, server registration, tests). Phase 4 lands last, once the MCP server covers what the skill does.
