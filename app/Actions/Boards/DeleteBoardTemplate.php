<?php

namespace App\Actions\Boards;

use App\Models\BoardTemplate;
use Lorisleiva\Actions\Concerns\AsAction;

class DeleteBoardTemplate
{
    use AsAction;

    /**
     * Delete a board template. Boards created from it are not affected.
     */
    public function handle(BoardTemplate $template): void
    {
        $template->delete();
    }
}
