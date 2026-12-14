<?php

namespace App\Mcp\Tools;

use App\Mcp\Exceptions\ToolException;
use App\Mcp\Tools\Concerns\ResolvesModels;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Base class for PulseBoard MCP tools.
 *
 * - Resolves the token-authenticated user (Sanctum or OAuth) and enforces the token ability
 *   the tool needs ($ability), mirroring routes/api.php: reads need no extra
 *   ability, content mutations need "write".
 * - Converts expected failures (ToolException, policy denials, missing
 *   records, abort()s inside actions) into tool errors the agent can read.
 *   Validation errors are converted by laravel/mcp itself.
 * - Tools that declare an outputSchema() return their JSON as structured
 *   content as well as text (see json()).
 *
 * Tools are resolved from the container per request and must not keep state
 * in static properties (Octane workers are long-lived).
 */
abstract class PulseBoardTool extends Tool
{
    use ResolvesModels;

    /**
     * Token ability required to call the tool, or null for read-only tools.
     */
    protected ?string $ability = null;

    private const IDENTIFIER_ARGUMENTS = ['task', 'board', 'team', 'column', 'parent', 'parent_task', 'depends_on', 'target_board'];

    public function handle(Request $request): Response|ResponseFactory
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return Response::error('Unauthenticated. Connect with a PulseBoard API token (Authorization: Bearer <token>) or sign in with OAuth.');
        }

        // Agents often send task numbers as JSON numbers; identifiers are
        // validated as strings.
        foreach (self::IDENTIFIER_ARGUMENTS as $key) {
            if (is_int($value = $request->get($key))) {
                $request->merge([$key => (string) $value]);
            }
        }

        try {
            if ($this->ability !== null) {
                $this->ensureTokenAbility($user, $this->ability);
            }

            return $this->run($request, $user);
        } catch (ToolException $e) {
            return Response::error($e->getMessage());
        } catch (AuthorizationException $e) {
            return Response::error($e->getMessage() ?: 'You are not allowed to do that.');
        } catch (ModelNotFoundException) {
            return Response::error('The requested record was not found.');
        } catch (HttpExceptionInterface $e) {
            return Response::error($e->getMessage() ?: "Request failed (HTTP {$e->getStatusCode()}).");
        }
    }

    abstract protected function run(Request $request, User $user): Response|ResponseFactory;

    /**
     * Works for both token types: Sanctum personal access tokens carry
     * abilities, OAuth (Passport) tokens carry scopes with the same names
     * (see App\Mcp\Support\OAuthAccess), and $user->tokenCan() checks
     * whichever token authenticated the request.
     */
    protected function ensureTokenAbility(User $user, string $ability): void
    {
        if ($user->currentAccessToken() === null || ! $user->tokenCan($ability)) {
            throw new ToolException(
                "Permission denied: this tool changes data and requires an API token with the \"{$ability}\" ability, "
                .'which the current token does not have. Ask the user for a token with that access (Profile → API tokens), '
                ."or, if they connected with OAuth, to reconnect and choose \"{$ability}\" access on the consent screen."
            );
        }
    }

    /**
     * Policy check that reports a readable tool error instead of a 403.
     */
    protected function authorizeFor(User $user, string $ability, mixed $arguments, string $message): void
    {
        if (Gate::forUser($user)->denies($ability, $arguments)) {
            throw new ToolException($message);
        }
    }

    protected function limit(Request $request, ?int $default = null): int
    {
        $max = (int) config('mcp_server.max_limit', 200);
        $default ??= (int) config('mcp_server.default_limit', 50);
        $limit = (int) ($request->get('limit') ?? $default);

        return max(1, min($limit, $max));
    }

    protected function offset(Request $request): int
    {
        return max(0, (int) ($request->get('offset') ?? 0));
    }

    /**
     * Encode tool output as compact JSON text.
     *
     * When the tool declares an outputSchema(), the same data is also sent
     * as structuredContent. laravel/mcp mirrors structured content into a
     * text block, so clients that ignore structuredContent get exactly the
     * JSON text they got before. Either way the text is the same bytes.
     */
    protected function json(array $data): Response|ResponseFactory
    {
        $json = json_encode(
            $data,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE,
        );

        if (! $this->hasOutputSchema()) {
            return Response::text($json);
        }

        // Decode the encoded text rather than passing $data on, so invalid
        // UTF-8 is already substituted (Response::structured() would throw).
        return Response::structured(json_decode($json, true, flags: JSON_THROW_ON_ERROR));
    }

    protected function hasOutputSchema(): bool
    {
        return $this->outputSchema(new JsonSchemaTypeFactory) !== [];
    }

    /**
     * Pagination envelope for list tools.
     */
    protected function page(string $key, array $items, int $total, int $offset, int $limit, array $extra = []): Response|ResponseFactory
    {
        $hasMore = $offset + count($items) < $total;

        return $this->json([
            ...$extra,
            'total' => $total,
            'offset' => $offset,
            'limit' => $limit,
            'has_more' => $hasMore,
            ...($hasMore ? ['next_offset' => $offset + count($items)] : []),
            $key => $items,
        ]);
    }
}
