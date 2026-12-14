<?php

namespace App\Mcp\Methods;

use App\Mcp\Resources\BoardResource;
use App\Mcp\Resources\PulseBoardResource;
use App\Models\Board;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use Laravel\Mcp\Server\Contracts\Method;
use Laravel\Mcp\Server\Pagination\CursorPaginator;
use Laravel\Mcp\Server\ServerContext;
use Laravel\Mcp\Server\Skill;
use Laravel\Mcp\Server\Skills\SkillResource;
use Laravel\Mcp\Transport\JsonRpcRequest;
use Laravel\Mcp\Transport\JsonRpcResponse;

/**
 * resources/list: the server's fixed resources (none at the moment) plus
 * one entry per active board on the user's teams, as concrete
 * pulseboard://{team}/{board} URIs. Reading them goes through
 * BoardResource's template. Tasks are not listed: there are too many;
 * clients reach them through the task template.
 */
class ListResources implements Method
{
    /** Most boards listed, like list_boards. */
    public const MAX_BOARDS = 500;

    public function handle(JsonRpcRequest $request, ServerContext $context): JsonRpcResponse
    {
        $request->validate([
            'cursor' => ['nullable', 'string'],
            'per_page' => ['nullable', 'integer:strict', 'min:1'],
        ]);

        $items = $context->resources()
            ->concat($context->skills()->map(fn (Skill $skill): SkillResource => $skill->resource('SKILL.md')))
            ->map(fn ($resource) => $resource->toArray())
            ->concat($this->boards($request->toRequest()->user()));

        $paginator = new CursorPaginator(
            items: $items->values(),
            perPage: $context->perPage($request->get('per_page')),
            cursor: $request->cursor(),
        );

        return JsonRpcResponse::result($request->id, $paginator->paginate('resources'));
    }

    /**
     * @return list<array<string, string>>
     */
    private function boards(mixed $user): array
    {
        if (! $user instanceof User) {
            return [];
        }

        $template = app(BoardResource::class);

        return Board::query()
            ->whereIn('team_id', TeamMember::query()->where('user_id', $user->id)->select('team_id'))
            ->active()
            ->with('team:id,name,slug')
            ->orderBy(Team::query()->select('name')->whereColumn('teams.id', 'boards.team_id'))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->limit(self::MAX_BOARDS)
            ->get()
            ->map(fn (Board $board) => [
                'name' => $board->team->slug.'/'.$board->slug,
                'title' => $board->name.' ('.$board->team->name.')',
                'description' => 'Board "'.$board->name.'" on team "'.$board->team->name.'": columns, labels, members, custom fields and open tasks.',
                'mimeType' => $template->mimeType(),
                'uri' => PulseBoardResource::boardUri($board->team->slug, $board->slug),
            ])
            ->values()->all();
    }
}
