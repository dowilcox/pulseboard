<?php

namespace App\Actions\Gitlab;

use App\Models\TaskGitlabRef;
use Lorisleiva\Actions\Concerns\AsAction;

class RemoveTaskGitlabRef
{
    use AsAction;

    /**
     * Unlink a branch or merge request from its task. Nothing changes in GitLab.
     */
    public function handle(TaskGitlabRef $ref): void
    {
        $ref->delete();
    }
}
