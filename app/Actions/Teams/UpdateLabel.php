<?php

namespace App\Actions\Teams;

use App\Models\Label;
use Lorisleiva\Actions\Concerns\AsAction;

class UpdateLabel
{
    use AsAction;

    /**
     * Rename or recolor a label.
     *
     * @param  array{name?: string, color?: string}  $data
     */
    public function handle(Label $label, array $data): Label
    {
        $label->update($data);

        return $label->refresh();
    }
}
