<?php

namespace App\Mcp\Tools;

use App\Actions\Gitlab\SetTaskGitlabProject;
use App\Mcp\Exceptions\ToolException;
use App\Mcp\Support\Presenter;
use App\Models\GitlabProject;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('set_gitlab_project')]
#[Description('Choose which of the team\'s linked GitLab projects a task belongs to (needed before create_gitlab_branch / create_merge_request), or clear it with project "none". The response lists the team\'s linked projects; projects are linked to a team by an admin in Team settings → Integrations. Existing branch and merge request links stay. Requires a token with the "write" ability.')]
#[IsIdempotent]
class SetGitlabProject extends PulseBoardTool
{
    protected ?string $ability = 'write';

    public function schema(JsonSchema $schema): array
    {
        return [
            'task' => $schema->string()->description('Task UUID, or task number together with `board`, or "board-slug#12".')->required(),
            'board' => $schema->string()->description('Board UUID, slug, or "team-slug/board-slug". Required when `task` is a number.'),
            'team' => $schema->string()->description('Team slug or UUID; only needed when a board slug is ambiguous.'),
            'project' => $schema->string()->description('Linked project UUID, name or path ("group/project"), or "none" to clear.')->required(),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $request->validate([
            'task' => ['required', 'string', 'max:255'],
            'board' => ['nullable', 'string', 'max:255'],
            'team' => ['nullable', 'string', 'max:255'],
            'project' => ['required', 'string', 'max:255'],
        ]);

        $task = $this->resolveTask($user, $request->get('task'), $request->get('board'), $request->get('team'));
        $this->authorizeFor($user, 'update', $task, 'You are not allowed to change this task.');

        $projects = $task->board->team->gitlabProjects()->orderBy('path_with_namespace')->get();
        $ref = trim((string) $request->get('project'));

        $project = in_array(mb_strtolower($ref), ['none', 'null'], true) ? null : $this->project($projects, $ref);

        $task = SetTaskGitlabProject::run($task, $project?->id);

        return $this->json([
            'task' => Presenter::relatedTask($task),
            'project' => $task->gitlabProject ? Presenter::gitlabProject($task->gitlabProject) : null,
            'available_projects' => $projects->map(fn (GitlabProject $p) => Presenter::gitlabProject($p))->values()->all(),
        ]);
    }

    /**
     * @param  Collection<int, GitlabProject>  $projects  The team's linked projects.
     */
    private function project(Collection $projects, string $ref): GitlabProject
    {
        $needle = mb_strtolower($ref);

        $matches = Str::isUuid($ref)
            ? $projects->where('id', $ref)
            : $projects->filter(fn (GitlabProject $p) => mb_strtolower($p->path_with_namespace) === $needle || mb_strtolower($p->name) === $needle);

        if ($matches->count() === 1) {
            return $matches->first();
        }

        $available = $projects->pluck('path_with_namespace')->map(fn ($p) => "\"{$p}\"")->implode(', ');

        if ($projects->isEmpty()) {
            throw new ToolException('This team has no linked GitLab projects. A team admin can link one in Team settings → Integrations.');
        }

        throw new ToolException($matches->isEmpty()
            ? "GitLab project \"{$ref}\" is not linked to this team. Linked projects: {$available}."
            : "Several linked projects match \"{$ref}\"; pass the path or UUID. Linked projects: {$available}.");
    }
}
