<?php

namespace App\Actions\Figma;

use App\Models\TaskFigmaLink;
use Lorisleiva\Actions\Concerns\AsAction;

class UnlinkFigmaFile
{
    use AsAction;

    /**
     * Remove a Figma link from its task. Nothing changes in Figma.
     */
    public function handle(TaskFigmaLink $link): void
    {
        $link->delete();
    }
}
