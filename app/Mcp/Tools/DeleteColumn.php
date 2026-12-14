<?php

namespace App\Mcp\Tools;

use App\Actions\Boards\DeleteColumn as DeleteColumnAction;
use App\Mcp\Exceptions\ToolException;
use App\Mcp\Support\Presenter;
use App\Models\Column;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('delete_column')]
#[Description('Delete a column from a board. Its tasks are never deleted: they move to the end of `move_tasks_to` (required when the column has tasks), keeping their order, and are completed or reopened to match that column\'s done flag. The last column of a board cannot be deleted. Team admins and owners only. Requires a token with the "manage" ability and confirm=true.')]
#[IsDestructive]
class DeleteColumn extends ManageTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'board' => $schema->string()->description('Board UUID, slug, or "team-slug/board-slug".')->required(),
            'team' => $schema->string()->description('Team slug or UUID; only needed when a board slug is ambiguous.'),
            'column' => $schema->string()->description('Column UUID or name to delete.')->required(),
            'move_tasks_to' => $schema->string()->description('Column UUID or name that receives the deleted column\'s tasks. Required when the column has tasks.'),
            'confirm' => $schema->boolean()->description('Must be true to delete.')->required(),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $validated = $request->validate([
            'board' => ['required', 'string', 'max:255'],
            'team' => ['nullable', 'string', 'max:255'],
            'column' => ['required', 'string', 'max:255'],
            'move_tasks_to' => ['nullable', 'string', 'max:255'],
            'confirm' => ['required', 'boolean'],
        ]);

        if (! $request->boolean('confirm')) {
            throw new ToolException('Not deleted: pass confirm=true to delete the column.');
        }

        $board = $this->resolveBoard($user, $validated['board'], $validated['team'] ?? null);
        $this->authorizeFor($user, 'manageColumns', $board, 'Only team admins and owners can change a board\'s columns.');

        $column = $this->resolveColumn($board, $validated['column']);
        $others = $board->columns()->whereKeyNot($column->id)->get();

        if ($others->isEmpty()) {
            throw new ToolException('This is the board\'s only column; a board needs at least one column.');
        }

        $taskCount = $column->tasks()->count();

        if (filled($validated['move_tasks_to'] ?? null)) {
            $target = $this->resolveColumn($board, $validated['move_tasks_to']);

            if ($target->id === $column->id) {
                throw new ToolException('`move_tasks_to` must be a different column from the one being deleted.');
            }
        } elseif ($taskCount > 0) {
            throw new ToolException("Column \"{$column->name}\" has {$taskCount} ".($taskCount === 1 ? 'task' : 'tasks')
                .'. Pass `move_tasks_to` with the column that should receive them: '
                .$others->pluck('name')->map(fn ($n) => "\"{$n}\"")->implode(', ').'.');
        } else {
            // Always pass a target, so tasks added meanwhile are moved, never deleted.
            $target = $others->first();
        }

        DeleteColumnAction::run($column, $target);

        return $this->json(Presenter::compact([
            'deleted' => true,
            'column' => $column->name,
            'tasks_moved' => $taskCount,
            'moved_to' => $taskCount > 0 ? $target->name : null,
            'board' => Presenter::board($board),
            'columns' => $board->columns()->get()->map(fn (Column $c) => Presenter::column($c))->values()->all(),
        ]));
    }
}
