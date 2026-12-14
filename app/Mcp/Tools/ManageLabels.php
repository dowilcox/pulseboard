<?php

namespace App\Mcp\Tools;

use App\Actions\Teams\CreateLabel;
use App\Actions\Teams\DeleteLabel;
use App\Actions\Teams\UpdateLabel;
use App\Http\Requests\StoreLabelRequest;
use App\Mcp\Exceptions\ToolException;
use App\Mcp\Support\Presenter;
use App\Models\Label;
use App\Models\Team;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('manage_labels')]
#[Description('Create, rename/recolor, or delete a team label (labels are shared by all of the team\'s boards; get_board lists them). action "create" needs `name` and `color`; "update" needs `label` and a new `name` and/or `color`; "delete" needs `label` and confirm=true and removes the label from every task. Use set_task_labels to put labels on tasks. Team admins and owners only. Requires a token with the "manage" ability.')]
#[IsDestructive]
class ManageLabels extends ManageTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'team' => $schema->string()->description('Team slug or UUID.')->required(),
            'action' => $schema->string()->enum(['create', 'update', 'delete'])->description('What to do.')->required(),
            'label' => $schema->string()->description('update/delete: the label\'s UUID or current name.'),
            'name' => $schema->string()->max(50)->description('create/update: label name (max 50 characters).'),
            'color' => $schema->string()->description('create/update: hex color like "#ef4444".'),
            'confirm' => $schema->boolean()->description('delete: must be true.'),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $request->validate([
            'team' => ['required', 'string', 'max:255'],
            'action' => ['required', 'in:create,update,delete'],
            'label' => ['nullable', 'string', 'max:255'],
            'confirm' => ['nullable', 'boolean'],
        ]);

        $team = $this->resolveTeam($user, $request->get('team'));
        $this->authorizeFor($user, 'update', $team, 'Only team admins and owners can manage labels.');

        return match ($request->get('action')) {
            'create' => $this->create($request, $team),
            'update' => $this->update($request, $team),
            'delete' => $this->delete($request, $team),
        };
    }

    private function create(Request $request, Team $team): Response
    {
        // Same rules as StoreLabelRequest (POST /teams/{team}/labels).
        $data = validator($request->all(['name', 'color']), (new StoreLabelRequest)->rules())->validate();

        $label = CreateLabel::run($team, $data);

        return $this->json(['created' => true, 'team' => $team->slug, 'label' => Presenter::label($label)]);
    }

    private function update(Request $request, Team $team): Response
    {
        $label = $this->label($team, $request->get('label'));

        // Same rules as PUT /teams/{team}/labels/{label}.
        $data = validator(array_filter($request->all(['name', 'color']), fn ($v) => $v !== null), [
            'name' => ['sometimes', 'string', 'max:50'],
            'color' => ['sometimes', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ])->validate();

        if ($data === []) {
            throw new ToolException('Nothing to change: pass a new `name` and/or `color`.');
        }

        $label = UpdateLabel::run($label, $data);

        return $this->json(['updated' => true, 'team' => $team->slug, 'label' => Presenter::label($label)]);
    }

    private function delete(Request $request, Team $team): Response
    {
        if (! $request->boolean('confirm')) {
            throw new ToolException('Not deleted: pass confirm=true to delete the label and remove it from every task.');
        }

        $label = $this->label($team, $request->get('label'));
        $summary = Presenter::label($label);
        $tasks = $label->tasks()->count();

        DeleteLabel::run($label);

        return $this->json(['deleted' => true, 'team' => $team->slug, 'label' => $summary, 'removed_from_tasks' => $tasks]);
    }

    private function label(Team $team, mixed $ref): Label
    {
        $ref = trim((string) $ref);

        if ($ref === '') {
            throw new ToolException('Pass `label` (UUID or name) for update and delete.');
        }

        $labels = $team->labels()->get();

        $label = Str::isUuid($ref)
            ? $labels->firstWhere('id', $ref)
            : $labels->first(fn (Label $l) => mb_strtolower($l->name) === mb_strtolower($ref));

        if (! $label) {
            $available = $labels->pluck('name')->map(fn ($n) => "\"{$n}\"")->implode(', ') ?: 'none';

            throw new ToolException("Label \"{$ref}\" was not found on team \"{$team->slug}\". Labels: {$available}.");
        }

        return $label;
    }
}
