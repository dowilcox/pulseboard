<?php

namespace App\Mcp\Tools;

use App\Actions\Boards\DeleteBoardTemplate as DeleteBoardTemplateAction;
use App\Mcp\Exceptions\ToolException;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('delete_board_template')]
#[Description('Delete one of your board templates. Boards created from it are not affected. You can delete only templates you created (app administrators can delete anyone\'s). Requires a token with the "write" ability and confirm=true.')]
#[IsDestructive]
class DeleteBoardTemplate extends PulseBoardTool
{
    protected ?string $ability = 'write';

    public function schema(JsonSchema $schema): array
    {
        return [
            'template' => $schema->string()->description('Board template UUID or name (see list_templates).')->required(),
            'confirm' => $schema->boolean()->description('Must be true to delete.')->required(),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $validated = $request->validate([
            'template' => ['required', 'string', 'max:255'],
            'confirm' => ['required', 'boolean'],
        ]);

        if (! $request->boolean('confirm')) {
            throw new ToolException('Not deleted: pass confirm=true to delete the board template.');
        }

        // Only your own templates (or anyone's for app admins) resolve, the
        // same rule as DELETE /api/v1/templates/{template}.
        $template = $this->resolveBoardTemplate($user, $validated['template']);
        $summary = ['id' => $template->id, 'name' => $template->name];

        DeleteBoardTemplateAction::run($template);

        return $this->json(['deleted' => true, 'template' => $summary]);
    }
}
