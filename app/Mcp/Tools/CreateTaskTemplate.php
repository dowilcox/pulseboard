<?php

namespace App\Mcp\Tools;

use App\Actions\Tasks\CreateTaskTemplate as CreateTaskTemplateAction;
use App\Mcp\Support\Presenter;
use App\Mcp\Support\RichText;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('create_task_template')]
#[Description('Create a task template for a team, to pre-fill new tasks (create_task_from_template, or a board\'s default template). Give it a name and any of: Markdown description, priority, effort estimate, labels, checklist items. To copy an existing task, use save_task_as_template instead. Only team admins and owners can create task templates. Requires a token with the "write" ability.')]
class CreateTaskTemplate extends PulseBoardTool
{
    protected ?string $ability = 'write';

    public function schema(JsonSchema $schema): array
    {
        return [
            'team' => $schema->string()->description('Team slug or UUID.')->required(),
            'name' => $schema->string()->max(255)->description('Template name; also the default title of tasks created from it.')->required(),
            'description' => $schema->string()->description('Description in Markdown. Mention members with <@USER_ID>.'),
            'priority' => $schema->string()->enum(['urgent', 'high', 'medium', 'low', 'none'])->description('Priority. Default "none".'),
            'effort_estimate' => $schema->integer()->min(0)->description('Effort estimate.'),
            'labels' => $schema->array()->items($schema->string())->description('Label names or UUIDs of the team.'),
            'checklist' => $schema->array()->items($schema->string())->description('Checklist item texts.'),
            'checklist_title' => $schema->string()->description('Title for the checklist (default "Checklist").'),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $validated = $request->validate([
            'team' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:50000'],
            'priority' => ['nullable', 'in:urgent,high,medium,low,none'],
            'effort_estimate' => ['nullable', 'integer', 'min:0'],
            'labels' => ['nullable', 'array', 'max:50'],
            'labels.*' => ['string', 'max:255'],
            'checklist' => ['nullable', 'array', 'max:100'],
            'checklist.*' => ['string', 'max:1000'],
            'checklist_title' => ['nullable', 'string', 'max:255'],
        ]);

        $team = $this->resolveTeam($user, $validated['team']);
        $this->authorizeFor($user, 'update', $team, 'Only team admins and owners can create task templates.');

        $template = CreateTaskTemplateAction::run($team, [
            'name' => $validated['name'],
            'description_template' => RichText::fromMarkdown($validated['description'] ?? null, $team),
            'priority' => $validated['priority'] ?? 'none',
            'effort_estimate' => $validated['effort_estimate'] ?? null,
            'label_ids' => filled($validated['labels'] ?? null) ? $this->resolveLabelIds($team, $validated['labels']) : null,
            'checklists' => filled($validated['checklist'] ?? null) ? [[
                'id' => (string) Str::uuid(),
                'title' => ($validated['checklist_title'] ?? null) ?: 'Checklist',
                'items' => collect($validated['checklist'])->map(fn (string $text) => [
                    'id' => (string) Str::uuid(),
                    'text' => $text,
                    'completed' => false,
                ])->values()->all(),
            ]] : null,
            'created_by' => $user->id,
        ]);

        $template->load(['team:id,slug', 'creator:id,name']);

        return $this->json([
            'created' => true,
            'template' => Presenter::taskTemplate($template, $team->labels()->get(['id', 'name'])->keyBy('id')),
        ]);
    }
}
