<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\Presenter;
use App\Models\FigmaConnection;
use App\Models\GitlabProject;
use App\Models\TaskFigmaLink;
use App\Models\TaskGitlabRef;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_task_integrations')]
#[Description('GitLab and Figma details of a task: its GitLab project, branches and merge requests (state, pipeline status, URLs), and its linked Figma files and frames. Also lists the team\'s linked GitLab projects (for set_gitlab_project) and Figma connections (add_figma_link needs one when there are several), and the ids remove_gitlab_ref and remove_figma_link take. Check this before create_gitlab_branch or create_merge_request: those need the task to have a GitLab project.')]
#[IsReadOnly]
class GetTaskIntegrations extends PulseBoardTool
{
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
        $this->authorizeFor($user, 'view', $task, 'You are not allowed to view this task.');

        $team = $task->board->team;

        $refs = $task->gitlabRefs()->orderByDesc('created_at')->get();
        $links = $task->figmaLinks()->with('figmaConnection:id,name')->orderByDesc('created_at')->get();

        return $this->json([
            'task' => Presenter::relatedTask($task),
            'gitlab' => [
                'project' => $task->gitlabProject ? Presenter::gitlabProject($task->gitlabProject) : null,
                'branches' => $refs->where('ref_type', 'branch')
                    ->map(fn (TaskGitlabRef $ref) => Presenter::gitlabRef($ref))->values()->all(),
                'merge_requests' => $refs->where('ref_type', 'merge_request')
                    ->map(fn (TaskGitlabRef $ref) => Presenter::gitlabRef($ref))->values()->all(),
                'available_projects' => $team->gitlabProjects()->orderBy('path_with_namespace')->get()
                    ->map(fn (GitlabProject $project) => Presenter::gitlabProject($project))->values()->all(),
            ],
            'figma' => [
                'links' => $links->map(fn (TaskFigmaLink $link) => Presenter::figmaLink($link))->values()->all(),
                'connections' => $team->figmaConnections()
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->get(['id', 'name'])
                    ->map(fn (FigmaConnection $connection) => ['id' => $connection->id, 'name' => $connection->name])
                    ->values()->all(),
            ],
        ]);
    }
}
