<?php

namespace App\Mcp\Tools;

use App\Actions\Boards\ReorderColumns as ReorderColumnsAction;
use App\Mcp\Exceptions\ToolException;
use App\Mcp\Support\Presenter;
use App\Models\Column;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('reorder_columns')]
#[Description('Put a board\'s columns in a new left-to-right order. List every column of the board exactly once (by name or UUID; get_board shows them); nothing else about the columns changes. Team admins and owners only. Requires a token with the "manage" ability.')]
#[IsIdempotent]
class ReorderColumns extends ManageTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'board' => $schema->string()->description('Board UUID, slug, or "team-slug/board-slug".')->required(),
            'team' => $schema->string()->description('Team slug or UUID; only needed when a board slug is ambiguous.'),
            'columns' => $schema->array()->items($schema->string())->description('Every column of the board, by name or UUID, in the new order.')->required(),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $validated = $request->validate([
            'board' => ['required', 'string', 'max:255'],
            'team' => ['nullable', 'string', 'max:255'],
            'columns' => ['required', 'array', 'min:1', 'max:100'],
            'columns.*' => ['required', 'string', 'max:255'],
        ]);

        $board = $this->resolveBoard($user, $validated['board'], $validated['team'] ?? null);
        $this->authorizeFor($user, 'manageColumns', $board, 'Only team admins and owners can change a board\'s columns.');

        $existing = $board->columns()->get();
        $ordered = collect($validated['columns'])->map(fn (string $ref) => $this->resolveColumn($board, $ref));

        $missing = $existing->whereNotIn('id', $ordered->pluck('id'));

        if ($ordered->pluck('id')->duplicates()->isNotEmpty() || $missing->isNotEmpty()) {
            throw new ToolException('List every column of the board exactly once. Current columns: '
                .$existing->pluck('name')->map(fn ($n) => "\"{$n}\"")->implode(', ').'.');
        }

        // ReorderColumns syncs the whole column set, so send each column's
        // current settings with its new position.
        $board = ReorderColumnsAction::run($board, $ordered->values()->map(fn (Column $column, int $index) => [
            'id' => $column->id,
            'name' => $column->name,
            'color' => $column->color,
            'wip_limit' => $column->wip_limit,
            'is_done_column' => (bool) $column->is_done_column,
            'sort_order' => $index,
        ])->all());

        return $this->json([
            'updated' => true,
            'board' => Presenter::board($board),
            'columns' => $board->columns()->get()->map(fn (Column $column) => Presenter::column($column))->values()->all(),
        ]);
    }
}
