<?php

namespace App\Mcp\Tools;

use App\Actions\Tasks\DeleteTaskTemplate as DeleteTaskTemplateAction;
use App\Mcp\Exceptions\ToolException;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('delete_task_template')]
#[Description('Delete one of a team\'s task templates. Tasks created from it are not affected; a board using it as its default template stops pre-filling new tasks. Only team admins and owners can delete task templates. Requires a token with the "write" ability and confirm=true.')]
#[IsDestructive]
class DeleteTaskTemplate extends PulseBoardTool
{
    protected ?string $ability = 'write';

    public function schema(JsonSchema $schema): array
    {
        return [
            'team' => $schema->string()->description('Team slug or UUID.')->required(),
            'template' => $schema->string()->description('Task template UUID or name (see list_templates).')->required(),
            'confirm' => $schema->boolean()->description('Must be true to delete.')->required(),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $validated = $request->validate([
            'team' => ['required', 'string', 'max:255'],
            'template' => ['required', 'string', 'max:255'],
            'confirm' => ['required', 'boolean'],
        ]);

        if (! $request->boolean('confirm')) {
            throw new ToolException('Not deleted: pass confirm=true to delete the task template.');
        }

        $team = $this->resolveTeam($user, $validated['team']);
        $this->authorizeFor($user, 'update', $team, 'Only team admins and owners can delete task templates.');

        $template = $this->resolveTaskTemplate($team, $validated['template']);
        $summary = ['id' => $template->id, 'name' => $template->name];

        DeleteTaskTemplateAction::run($template);

        return $this->json(['deleted' => true, 'team' => $team->slug, 'template' => $summary]);
    }
}
