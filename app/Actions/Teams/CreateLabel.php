<?php

namespace App\Actions\Teams;

use App\Models\Label;
use App\Models\Team;
use Lorisleiva\Actions\Concerns\AsAction;

class CreateLabel
{
    use AsAction;

    /**
     * Add a label to the team.
     *
     * @param  array{name: string, color: string}  $data  Validated by StoreLabelRequest.
     */
    public function handle(Team $team, array $data): Label
    {
        return $team->labels()->create($data);
    }
}
