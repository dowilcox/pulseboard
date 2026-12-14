<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\Presenter;
use App\Models\BoardTemplate;
use App\Models\Label;
use App\Models\TaskTemplate;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_templates')]
#[Description('List templates. Task templates belong to a team and pre-fill a new task (title, Markdown description, priority, effort, labels, checklists); use them with create_task_from_template. Board templates are personal (the ones you created) and define a board\'s columns; with a "manage" token, create_board can use them. Pass `team` to limit task templates to one team.')]
#[IsReadOnly]
class ListTemplates extends PulseBoardTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'kind' => $schema->string()->enum(['task', 'board', 'all'])->description('Which templates to list. Default "all".'),
            'team' => $schema->string()->description('Team slug or UUID: only task templates of this team. Default: all your teams.'),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $request->validate([
            'kind' => ['nullable', 'in:task,board,all'],
            'team' => ['nullable', 'string', 'max:255'],
        ]);

        $kind = $request->get('kind') ?: 'all';
        $result = [];

        if ($kind !== 'board') {
            $teamIds = filled($request->get('team'))
                ? [$this->resolveTeam($user, $request->get('team'))->id]
                : $this->memberTeamIds($user);

            $templates = TaskTemplate::query()
                ->whereIn('team_id', $teamIds)
                ->with(['team:id,slug', 'creator:id,name'])
                ->orderBy('name')
                ->get();

            $labels = Label::query()
                ->whereIn('team_id', $templates->pluck('team_id')->unique())
                ->get(['id', 'name'])
                ->keyBy('id');

            $result['task_templates'] = $templates
                ->map(fn (TaskTemplate $template) => Presenter::taskTemplate($template, $labels))
                ->values()->all();
        }

        if ($kind !== 'task') {
            // Same scope as GET /api/v1/templates: the templates you created.
            $result['board_templates'] = BoardTemplate::query()
                ->where('created_by', $user->id)
                ->with('creator:id,name')
                ->orderBy('name')
                ->get()
                ->map(fn (BoardTemplate $template) => Presenter::boardTemplate($template))
                ->values()->all();
        }

        return $this->json($result);
    }
}
