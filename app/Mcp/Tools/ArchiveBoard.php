<?php

namespace App\Mcp\Tools;

use App\Actions\Boards\ArchiveBoard as ArchiveBoardAction;
use App\Mcp\Support\Presenter;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('archive_board')]
#[Description('Archive a board: it disappears from the team\'s board list and no new tasks can be added, but nothing is deleted and a team admin can restore it in the web UI. Boards cannot be deleted over MCP. Team admins and owners only. Requires a token with the "manage" ability.')]
#[IsIdempotent]
class ArchiveBoard extends ManageTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'board' => $schema->string()->description('Board UUID, slug, or "team-slug/board-slug".')->required(),
            'team' => $schema->string()->description('Team slug or UUID; only needed when a board slug is ambiguous.'),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $request->validate([
            'board' => ['required', 'string', 'max:255'],
            'team' => ['nullable', 'string', 'max:255'],
        ]);

        $board = $this->resolveBoard($user, $request->get('board'), $request->get('team'));
        $this->authorizeFor($user, 'delete', $board, 'Only team admins and owners can archive boards.');

        $wasArchived = (bool) $board->is_archived;

        if (! $wasArchived) {
            $board = ArchiveBoardAction::run($board)->load('team');
        }

        return $this->json([
            'archived' => true,
            'changed' => ! $wasArchived,
            'board' => Presenter::board($board),
        ]);
    }
}
