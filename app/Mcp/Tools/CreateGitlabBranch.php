<?php

namespace App\Mcp\Tools;

use App\Actions\Gitlab\CreateBranchFromTask;
use App\Exceptions\GitlabApiException;
use App\Mcp\Exceptions\ToolException;
use App\Mcp\Support\Presenter;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Log;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('create_gitlab_branch')]
#[Description('Create a GitLab branch for a task in the task\'s GitLab project, named "pb-<number>-<title-slug>" and branched from the project\'s default branch, and link it to the task. Use it to start work on a task ("start work on #42"), then check out the returned branch name. The task must already have a GitLab project (set in the web UI; see get_task_integrations) and no branch yet. Requires a token with the "write" ability.')]
#[IsOpenWorld]
class CreateGitlabBranch extends PulseBoardTool
{
    protected ?string $ability = 'write';

    public function schema(JsonSchema $schema): array
    {
        return [
            'task' => $schema->string()->description('Task UUID, or task number together with `board`, or "board-slug#12".')->required(),
            'board' => $schema->string()->description('Board UUID, slug, or "team-slug/board-slug". Required when `task` is a number.'),
            'team' => $schema->string()->description('Team slug or UUID; only needed when a board slug is ambiguous.'),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $request->validate([
            'task' => ['required', 'string', 'max:255'],
            'board' => ['nullable', 'string', 'max:255'],
            'team' => ['nullable', 'string', 'max:255'],
        ]);

        $task = $this->resolveTask($user, $request->get('task'), $request->get('board'), $request->get('team'));
        $this->authorizeFor($user, 'update', $task, 'You are not allowed to change this task.');

        $project = $task->gitlabProject;

        if (! $project) {
            throw new ToolException('No GitLab project is set for this task. Ask the user to choose one in the task\'s GitLab panel in PulseBoard.');
        }

        try {
            $ref = CreateBranchFromTask::run($task, $project);
        } catch (GitlabApiException $e) {
            Log::error('GitLab branch creation failed', [
                'task_id' => $task->id,
                'project_id' => $project->id,
                'error' => $e->getMessage(),
            ]);

            throw new ToolException('GitLab rejected the request: '.$e->getMessage());
        }

        return $this->json([
            'created' => true,
            'branch' => Presenter::gitlabRef($ref),
            'project' => Presenter::gitlabProject($project),
            'task' => Presenter::relatedTask($task),
        ]);
    }
}
