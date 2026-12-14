<?php

namespace App\Mcp\Resources;

use App\Mcp\Exceptions\ResourceNotFound;
use App\Mcp\Exceptions\ToolException;
use App\Mcp\Tools\Concerns\ResolvesModels;
use App\Models\Board;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Completions\CompletionResponse;
use Laravel\Mcp\Server\Contracts\Completable;
use Laravel\Mcp\Server\Contracts\HasUriTemplate;
use Laravel\Mcp\Server\Resource;

/**
 * Base class for PulseBoard's read-only resource templates.
 *
 * Resources resolve models with the same ResolvesModels lookups as the
 * tools, so they only ever see the authenticated user's teams and apply
 * the same view policies. Anything that cannot be resolved (another team's
 * board, a missing task, a malformed number) is reported as "not found",
 * with the same error as a URI that matches no resource. Reading needs no
 * token ability, like the read tools.
 *
 * Template variables also complete (completion/complete) to the user's
 * teams, boards and open task numbers.
 */
abstract class PulseBoardResource extends Resource implements Completable, HasUriTemplate
{
    use ResolvesModels;

    public const SCHEME = 'pulseboard';

    protected string $mimeType = 'text/markdown';

    /** Most completion values returned (the protocol caps it at 100). */
    private const MAX_COMPLETIONS = 100;

    public function handle(Request $request): Response
    {
        $uri = (string) $request->uri();
        $user = $request->user();

        if (! $user instanceof User) {
            throw new ResourceNotFound($uri);
        }

        try {
            return Response::text($this->render($request, $user));
        } catch (ToolException) {
            throw new ResourceNotFound($uri);
        }
    }

    /**
     * Render the resource as Markdown.
     *
     * @throws ToolException when something in the URI cannot be resolved.
     */
    abstract protected function render(Request $request, User $user): string;

    /**
     * @return list<string>
     */
    abstract protected function completions(User $user, string $argument, string $value, array $context): array;

    public function complete(string $argument, string $value, array $context): CompletionResponse
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return CompletionResponse::empty();
        }

        try {
            $values = $this->completions($user, $argument, trim($value), $context);
        } catch (ToolException) {
            return CompletionResponse::empty();
        }

        return CompletionResponse::result(array_slice(array_values(array_unique($values)), 0, self::MAX_COMPLETIONS));
    }

    public static function boardUri(string $teamSlug, string $boardSlug): string
    {
        return self::SCHEME.'://'.$teamSlug.'/'.$boardSlug;
    }

    /**
     * The board named by the URI's {team} and {board}. The board may be
     * given by UUID, but it must then belong to the team in the URI.
     *
     * @throws ToolException
     */
    protected function boardFromUri(User $user, Request $request): Board
    {
        $teamRef = $this->segment($request, 'team');
        $board = $this->resolveBoard($user, $this->segment($request, 'board'), $teamRef);

        if (! in_array($teamRef, [$board->team->slug, $board->team->id], true)) {
            throw new ToolException('Board not found on this team.');
        }

        return $board;
    }

    /**
     * @throws ToolException
     */
    protected function segment(Request $request, string $name): string
    {
        $value = rawurldecode(trim((string) $request->get($name)));

        if ($value === '' || str_contains($value, '/')) {
            throw new ToolException("Missing {$name}.");
        }

        return $value;
    }

    /**
     * Team slugs of the user that start with $value.
     *
     * @return list<string>
     */
    protected function teamCompletions(User $user, string $value): array
    {
        return $user->teams()->orderBy('slug')->pluck('slug')
            ->filter(fn (string $slug) => str_starts_with($slug, Str::lower($value)))
            ->values()->all();
    }

    /**
     * Active board slugs that start with $value: on the team already chosen
     * in $context, or across all the user's teams.
     *
     * @return list<string>
     */
    protected function boardCompletions(User $user, string $value, array $context): array
    {
        $teamRef = trim((string) ($context['team'] ?? ''));

        $query = $teamRef !== ''
            ? $this->resolveTeam($user, $teamRef)->boards()
            : Board::query()->whereIn('team_id', $this->memberTeamIds($user));

        return $query->active()->orderBy('slug')->pluck('slug')
            ->filter(fn (string $slug) => str_starts_with($slug, Str::lower($value)))
            ->values()->all();
    }
}
