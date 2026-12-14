<?php

namespace App\Mcp\Tools;

use App\Actions\Boards\UpdateColumn as UpdateColumnAction;
use App\Mcp\Exceptions\ToolException;
use App\Mcp\Support\Presenter;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('update_column')]
#[Description('Rename a column or change its color, WIP limit (null removes it) or done-column flag. Only the fields you pass change. Making a column the done column unmarks the previous one. Use reorder_columns to move columns. Team admins and owners only. Requires a token with the "manage" ability.')]
#[IsIdempotent]
class UpdateColumn extends ManageTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'board' => $schema->string()->description('Board UUID, slug, or "team-slug/board-slug".')->required(),
            'team' => $schema->string()->description('Team slug or UUID; only needed when a board slug is ambiguous.'),
            'column' => $schema->string()->description('Column UUID or current name.')->required(),
            'name' => $schema->string()->max(255)->description('New column name.'),
            'color' => $schema->string()->description('Hex color like "#22c55e".'),
            'wip_limit' => $schema->integer()->min(1)->description('Work-in-progress limit; null removes the limit.'),
            'is_done_column' => $schema->boolean()->description('Whether this is the board\'s done column.'),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        // Same rules as UpdateColumnRequest.
        $validated = $request->validate([
            'board' => ['required', 'string', 'max:255'],
            'team' => ['nullable', 'string', 'max:255'],
            'column' => ['required', 'string', 'max:255'],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'color' => ['sometimes', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'wip_limit' => ['nullable', 'integer', 'min:1'],
            'is_done_column' => ['sometimes', 'boolean'],
        ]);

        $board = $this->resolveBoard($user, $validated['board'], $validated['team'] ?? null);
        $this->authorizeFor($user, 'manageColumns', $board, 'Only team admins and owners can change a board\'s columns.');

        $column = $this->resolveColumn($board, $validated['column']);

        $data = array_intersect_key($validated, array_flip(['name', 'color', 'is_done_column']));

        if (array_key_exists('wip_limit', $request->all())) {
            $data['wip_limit'] = $validated['wip_limit'] ?? null;
        }

        if ($data === []) {
            throw new ToolException('Nothing to change: pass name, color, wip_limit or is_done_column.');
        }

        $column = UpdateColumnAction::run($column, $data);

        return $this->json([
            'updated' => true,
            'column' => Presenter::column($column),
            'board' => Presenter::board($board),
        ]);
    }
}
