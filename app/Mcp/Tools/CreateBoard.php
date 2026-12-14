<?php

namespace App\Mcp\Tools;

use App\Actions\Boards\CreateBoard as CreateBoardAction;
use App\Actions\Boards\CreateBoardFromTemplate;
use App\Mcp\Support\Presenter;
use App\Models\Board;
use App\Models\Column;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('create_board')]
#[Description('Create a board on a team. Without `template` it gets the default columns (To Do, In Progress, In Review, Done) and any team member may create it; with `template` (one of your board templates, see list_templates) it gets the template\'s columns and needs a team admin or owner. Add or change columns afterwards with the column tools. Requires a token with the "manage" ability.')]
class CreateBoard extends ManageTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'team' => $schema->string()->description('Team slug or UUID.')->required(),
            'name' => $schema->string()->max(255)->description('Board name. The URL slug is derived from it.')->required(),
            'description' => $schema->string()->max(1000)->description('Short plain-text description.'),
            'template' => $schema->string()->description('Board template UUID or name, to copy its columns.'),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $validated = $request->validate([
            'team' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'template' => ['nullable', 'string', 'max:255'],
        ]);

        $team = $this->resolveTeam($user, $validated['team']);
        $data = ['name' => $validated['name'], 'description' => $validated['description'] ?? null];

        if (filled($validated['template'] ?? null)) {
            // Same checks as POST /teams/{team}/templates/{template}/create-board.
            $this->authorizeFor($user, 'update', $team, 'Only team admins and owners can create a board from a template.');
            $template = $this->resolveBoardTemplate($user, $validated['template']);

            $board = CreateBoardFromTemplate::run($team, $template, $data);
        } else {
            $this->authorizeFor($user, 'create', [Board::class, $team], 'You are not allowed to create boards on this team.');

            $board = CreateBoardAction::run($team, $data);
        }

        $board->load('columns')->setRelation('team', $team);

        return $this->json([
            'created' => true,
            'board' => Presenter::board($board, $team),
            'columns' => $board->columns->sortBy('sort_order')->map(fn (Column $column) => Presenter::column($column))->values()->all(),
        ]);
    }
}
