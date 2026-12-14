<?php

namespace App\Mcp\Tools;

use App\Actions\Gitlab\RemoveTaskGitlabRef;
use App\Mcp\Exceptions\ToolException;
use App\Mcp\Support\Presenter;
use App\Models\TaskGitlabRef;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('remove_gitlab_ref')]
#[Description('Unlink a GitLab branch or merge request from a task. Only the link in PulseBoard is removed: nothing is deleted or closed in GitLab. Get refs from get_task_integrations. Requires a token with the "write" ability and confirm=true.')]
#[IsDestructive]
class RemoveGitlabRef extends PulseBoardTool
{
    protected ?string $ability = 'write';

    public function schema(JsonSchema $schema): array
    {
        return [
            'task' => $schema->string()->description('Task UUID, or task number together with `board`, or "board-slug#12".')->required(),
            'board' => $schema->string()->description('Board UUID, slug, or "team-slug/board-slug". Required when `task` is a number.'),
            'team' => $schema->string()->description('Team slug or UUID; only needed when a board slug is ambiguous.'),
            'ref' => $schema->string()->description('Ref id from get_task_integrations, a branch name, or a merge request as "!7".')->required(),
            'confirm' => $schema->boolean()->description('Must be true to remove the link.')->required(),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $request->validate([
            'task' => ['required', 'string', 'max:255'],
            'board' => ['nullable', 'string', 'max:255'],
            'team' => ['nullable', 'string', 'max:255'],
            'ref' => ['required', 'string', 'max:255'],
            'confirm' => ['required', 'boolean'],
        ]);

        if (! $request->boolean('confirm')) {
            throw new ToolException('Not removed: pass confirm=true to unlink the branch or merge request.');
        }

        $task = $this->resolveTask($user, $request->get('task'), $request->get('board'), $request->get('team'));
        $this->authorizeFor($user, 'update', $task, 'You are not allowed to change this task.');

        $refs = $task->gitlabRefs()->get();
        $needle = trim((string) $request->get('ref'));

        $matches = match (true) {
            Str::isUuid($needle) => $refs->where('id', $needle),
            (bool) preg_match('/^!(\d+)$/', $needle, $m) => $refs->where('ref_type', 'merge_request')->where('gitlab_iid', (int) $m[1]),
            default => $refs->where('ref_type', 'branch')->where('gitlab_ref', $needle),
        };

        if ($matches->count() !== 1) {
            throw new ToolException($matches->isEmpty()
                ? "\"{$needle}\" is not linked to this task. Use get_task_integrations to see its branches and merge requests."
                : "Several links match \"{$needle}\"; pass the ref id from get_task_integrations.");
        }

        /** @var TaskGitlabRef $ref */
        $ref = $matches->first();
        $summary = Presenter::gitlabRef($ref);

        RemoveTaskGitlabRef::run($ref);

        return $this->json([
            'removed' => true,
            'ref' => $summary,
            'task' => Presenter::relatedTask($task),
        ]);
    }
}
