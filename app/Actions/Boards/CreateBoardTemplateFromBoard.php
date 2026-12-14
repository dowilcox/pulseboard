<?php

namespace App\Actions\Boards;

use App\Models\Board;
use App\Models\BoardTemplate;
use App\Models\Column;
use App\Models\User;
use Lorisleiva\Actions\Concerns\AsAction;

class CreateBoardTemplateFromBoard
{
    use AsAction;

    /**
     * Snapshot a board's columns into a personal board template named
     * "<board> Template".
     *
     * Idempotent: if the user already has a template with that name and the
     * same columns (a double-click or retry), that template is returned
     * instead of a duplicate. Check `wasRecentlyCreated` to tell the cases
     * apart.
     */
    public function handle(Board $board, User $creator): BoardTemplate
    {
        $templateData = [
            'columns' => $board->columns()->orderBy('sort_order')->get()->map(fn (Column $col) => [
                'name' => $col->name,
                'color' => $col->color,
                'wip_limit' => $col->wip_limit,
                'is_done_column' => $col->is_done_column,
            ])->toArray(),
        ];

        $name = $board->name.' Template';

        $existing = BoardTemplate::where('created_by', $creator->id)
            ->where('name', $name)
            ->get()
            ->first(fn (BoardTemplate $template) => $template->template_data == $templateData);

        if ($existing) {
            return $existing;
        }

        return BoardTemplate::create([
            'name' => $name,
            'description' => 'Created from board "'.$board->name.'"',
            'created_by' => $creator->id,
            'template_data' => $templateData,
        ]);
    }
}
