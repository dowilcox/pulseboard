<?php

namespace App\Mcp\Tools;

use App\Actions\Tasks\CreateTaskTemplate;
use App\Mcp\Support\Presenter;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('save_task_as_template')]
#[Description('Save a task as a reusable task template for its team: the template copies the task\'s description, priority, effort estimate, labels and checklists (not its title, assignees, dates or custom fields). Only team admins and owners can create task templates. Requires a token with the "write" ability.')]
class SaveTaskAsTemplate extends PulseBoardTool
{
    protected ?string $ability = 'write';

    public function schema(JsonSchema $schema): array
    {
        return [
            'task' => $schema->string()->description('Task UUID, or task number together with `board`, or "board-slug#12".')->required(),
            'board' => $schema->string()->description('Board UUID, slug, or "team-slug/board-slug". Required when `task` is a number.'),
            'team' => $schema->string()->description('Team slug or UUID; only needed when a board slug is ambiguous.'),
            'name' => $schema->string()->max(255)->description('Template name.')->required(),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $request->validate([
            'task' => ['required', 'string', 'max:255'],
            'board' => ['nullable', 'string', 'max:255'],
            'team' => ['nullable', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
        ]);

        $task = $this->resolveTask($user, $request->get('task'), $request->get('board'), $request->get('team'));
        $team = $task->board->team;

        $this->authorizeFor($user, 'update', $team, 'Only team admins and owners can create task templates.');

        // Same fields as POST .../tasks/{task}/save-template.
        $template = CreateTaskTemplate::run($team, [
            'name' => $request->get('name'),
            'description_template' => $task->description,
            'priority' => $task->priority ?? 'none',
            'effort_estimate' => $task->effort_estimate,
            'checklists' => $task->checklists,
            'label_ids' => $task->labels->pluck('id')->toArray(),
            'created_by' => $user->id,
        ]);

        $template->load(['team:id,slug', 'creator:id,name']);

        return $this->json([
            'created' => true,
            'template' => Presenter::taskTemplate($template, $team->labels()->get(['id', 'name'])->keyBy('id')),
        ]);
    }
}
