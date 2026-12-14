<?php

namespace App\Actions\Teams;

use App\Models\Label;
use Lorisleiva\Actions\Concerns\AsAction;

class DeleteLabel
{
    use AsAction;

    /**
     * Delete a label. Its task assignments go with it (the pivot cascades).
     */
    public function handle(Label $label): void
    {
        $label->delete();
    }
}
