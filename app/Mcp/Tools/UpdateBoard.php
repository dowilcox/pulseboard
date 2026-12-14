<?php

namespace App\Mcp\Tools;

use App\Actions\Boards\UpdateBoard as UpdateBoardAction;
use App\Mcp\Exceptions\ToolException;
use App\Mcp\Support\Presenter;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('update_board')]
#[Description('Change a board\'s name (which also changes its URL slug), description, "auto move to done" setting (completing a task moves it to the done column), or default task template (pre-fills new tasks; "none" clears it). Only the fields you pass change. Team admins and owners only. Requires a token with the "manage" ability.')]
#[IsIdempotent]
class UpdateBoard extends ManageTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'board' => $schema->string()->description('Board UUID, slug, or "team-slug/board-slug".')->required(),
            'team' => $schema->string()->description('Team slug or UUID; only needed when a board slug is ambiguous.'),
            'name' => $schema->string()->max(255)->description('New board name.'),
            'description' => $schema->string()->max(1000)->description('New description; an empty string clears it.'),
            'auto_move_to_done' => $schema->boolean()->description('Move tasks to the done column when they are completed.'),
            'default_task_template' => $schema->string()->description('Task template UUID or name used to pre-fill new tasks, or "none" to clear.'),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $validated = $request->validate([
            'board' => ['required', 'string', 'max:255'],
            'team' => ['nullable', 'string', 'max:255'],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'auto_move_to_done' => ['sometimes', 'boolean'],
            'default_task_template' => ['nullable', 'string', 'max:255'],
        ]);

        $board = $this->resolveBoard($user, $validated['board'], $validated['team'] ?? null);
        $this->authorizeFor($user, 'update', $board, 'Only team admins and owners can change board settings.');

        $arguments = $request->all();
        $data = [];

        if (array_key_exists('name', $validated)) {
            $data['name'] = $validated['name'];
        }

        if (array_key_exists('description', $arguments)) {
            $data['description'] = filled($validated['description'] ?? null) ? $validated['description'] : null;
        }

        if (array_key_exists('auto_move_to_done', $validated)) {
            $data['settings'] = [...($board->settings ?? []), 'auto_move_to_done' => (bool) $validated['auto_move_to_done']];
        }

        if (array_key_exists('default_task_template', $arguments)) {
            $ref = trim((string) ($validated['default_task_template'] ?? ''));

            $data['default_task_template_id'] = in_array(mb_strtolower($ref), ['', 'none', 'null'], true)
                ? null
                : $this->resolveTaskTemplate($board->team, $ref)->id;
        }

        if ($data === []) {
            throw new ToolException('Nothing to change: pass name, description, auto_move_to_done or default_task_template.');
        }

        $board = UpdateBoardAction::run($board, $data)->load('team');

        return $this->json([
            'updated' => true,
            'board' => [
                ...Presenter::board($board),
                'auto_move_to_done' => (bool) $board->setting('auto_move_to_done', false),
                'default_task_template_id' => $board->default_task_template_id,
            ],
        ]);
    }
}
