<?php

namespace App\Mcp\Tools;

use App\Actions\Boards\CreateColumn as CreateColumnAction;
use App\Mcp\Support\Presenter;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('create_column')]
#[Description('Add a column to the end of a board (use reorder_columns to move it). A board has at most one done column: marking this one as the done column unmarks the current one, and tasks moved into it count as completed. Team admins and owners only. Requires a token with the "manage" ability.')]
class CreateColumn extends ManageTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'board' => $schema->string()->description('Board UUID, slug, or "team-slug/board-slug".')->required(),
            'team' => $schema->string()->description('Team slug or UUID; only needed when a board slug is ambiguous.'),
            'name' => $schema->string()->max(255)->description('Column name.')->required(),
            'color' => $schema->string()->description('Hex color like "#6366f1" (default).'),
            'wip_limit' => $schema->integer()->min(1)->description('Work-in-progress limit (max tasks in the column). Omit for none.'),
            'is_done_column' => $schema->boolean()->description('Make this the board\'s done column. Default false.'),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        // Same rules as StoreColumnRequest.
        $validated = $request->validate([
            'board' => ['required', 'string', 'max:255'],
            'team' => ['nullable', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'color' => ['sometimes', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'wip_limit' => ['nullable', 'integer', 'min:1'],
            'is_done_column' => ['sometimes', 'boolean'],
        ]);

        $board = $this->resolveBoard($user, $validated['board'], $validated['team'] ?? null);
        $this->authorizeFor($user, 'manageColumns', $board, 'Only team admins and owners can change a board\'s columns.');

        $column = CreateColumnAction::run($board, array_intersect_key(
            $validated,
            array_flip(['name', 'color', 'wip_limit', 'is_done_column']),
        ));

        return $this->json([
            'created' => true,
            'column' => Presenter::column($column->refresh()),
            'board' => Presenter::board($board),
        ]);
    }
}
