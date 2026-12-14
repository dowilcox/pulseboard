<?php

namespace App\Actions\Gitlab;

use App\Models\Task;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Lorisleiva\Actions\Concerns\AsAction;

class SetTaskGitlabProject
{
    use AsAction;

    /**
     * Link the task to one of its team's GitLab projects, or unlink it with
     * null. A project of another team is reported as not found.
     *
     * @throws ModelNotFoundException
     */
    public function handle(Task $task, ?string $gitlabProjectId): Task
    {
        if ($gitlabProjectId) {
            $task->board->team->gitlabProjects()->where('gitlab_projects.id', $gitlabProjectId)->firstOrFail();
        }

        $task->update(['gitlab_project_id' => $gitlabProjectId]);

        return $task->load('gitlabProject.connection');
    }
}
