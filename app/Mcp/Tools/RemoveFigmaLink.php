<?php

namespace App\Mcp\Tools;

use App\Actions\Figma\UnlinkFigmaFile;
use App\Mcp\Exceptions\ToolException;
use App\Mcp\Support\Presenter;
use App\Models\TaskFigmaLink;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('remove_figma_link')]
#[Description('Remove a Figma link from a task. Nothing changes in Figma. Get link ids from get_task_integrations. Requires a token with the "write" ability and confirm=true.')]
#[IsDestructive]
class RemoveFigmaLink extends PulseBoardTool
{
    protected ?string $ability = 'write';

    public function schema(JsonSchema $schema): array
    {
        return [
            'task' => $schema->string()->description('Task UUID, or task number together with `board`, or "board-slug#12".')->required(),
            'board' => $schema->string()->description('Board UUID, slug, or "team-slug/board-slug". Required when `task` is a number.'),
            'team' => $schema->string()->description('Team slug or UUID; only needed when a board slug is ambiguous.'),
            'link' => $schema->string()->description('Link id from get_task_integrations, its exact URL, or its name.')->required(),
            'confirm' => $schema->boolean()->description('Must be true to remove the link.')->required(),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $request->validate([
            'task' => ['required', 'string', 'max:255'],
            'board' => ['nullable', 'string', 'max:255'],
            'team' => ['nullable', 'string', 'max:255'],
            'link' => ['required', 'string', 'max:2048'],
            'confirm' => ['required', 'boolean'],
        ]);

        if (! $request->boolean('confirm')) {
            throw new ToolException('Not removed: pass confirm=true to remove the Figma link.');
        }

        $task = $this->resolveTask($user, $request->get('task'), $request->get('board'), $request->get('team'));
        $this->authorizeFor($user, 'update', $task, 'You are not allowed to change this task.');

        $links = $task->figmaLinks()->get();
        $needle = trim((string) $request->get('link'));

        $matches = Str::isUuid($needle)
            ? $links->where('id', $needle)
            : $links->filter(fn (TaskFigmaLink $l) => $l->url === $needle || mb_strtolower($l->name) === mb_strtolower($needle));

        if ($matches->count() !== 1) {
            throw new ToolException($matches->isEmpty()
                ? "\"{$needle}\" is not linked to this task. Use get_task_integrations to see its Figma links."
                : "Several Figma links match \"{$needle}\"; pass the link id from get_task_integrations.");
        }

        $link = $matches->first();
        $summary = Presenter::figmaLink($link);

        UnlinkFigmaFile::run($link);

        return $this->json([
            'removed' => true,
            'link' => $summary,
            'task' => Presenter::relatedTask($task),
        ]);
    }
}
