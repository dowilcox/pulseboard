<?php

namespace App\Mcp\Tools;

use App\Actions\Tasks\CreateTaskFromTemplate as CreateTaskFromTemplateAction;
use App\Mcp\Exceptions\ToolException;
use App\Models\Task;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('create_task_from_template')]
#[Description('Create a task from one of the team\'s task templates (see list_templates): the template supplies the description, priority, effort, labels and checklists, and its name is the title unless you pass `title`. Behaves like creating a task in the web UI (activity, real-time update, automations). Use create_task instead to set every field yourself. Requires a token with the "write" ability.')]
class CreateTaskFromTemplate extends PulseBoardTool
{
    protected ?string $ability = 'write';

    public function schema(JsonSchema $schema): array
    {
        return [
            'board' => $schema->string()->description('Board UUID, slug, or "team-slug/board-slug".')->required(),
            'team' => $schema->string()->description('Team slug or UUID; only needed when a board slug is ambiguous.'),
            'template' => $schema->string()->description('Task template UUID or name (a template of the board\'s team).')->required(),
            'title' => $schema->string()->max(255)->description('Task title. Default: the template\'s name.'),
            'column' => $schema->string()->description('Column UUID or name. Default: the board\'s first column.'),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $request->validate([
            'board' => ['required', 'string', 'max:255'],
            'team' => ['nullable', 'string', 'max:255'],
            'template' => ['required', 'string', 'max:255'],
            'title' => ['nullable', 'string', 'max:255'],
            'column' => ['nullable', 'string', 'max:255'],
        ]);

        $board = $this->resolveBoard($user, $request->get('board'), $request->get('team'));

        if ($board->is_archived) {
            throw new ToolException("Board \"{$board->slug}\" is archived; tasks cannot be added to it.");
        }

        $this->authorizeFor($user, 'create', [Task::class, $board], 'You are not allowed to create tasks on this board.');

        $template = $this->resolveTaskTemplate($board->team, $request->get('template'));
        $column = $this->resolveColumn($board, $request->get('column'));

        $task = CreateTaskFromTemplateAction::run($template, $column, $user, $request->get('title'));

        return $this->json(['created' => true, 'template' => $template->name, 'task' => GetTask::present($task->fresh())]);
    }
}
