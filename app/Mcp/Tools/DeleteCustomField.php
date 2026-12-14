<?php

namespace App\Mcp\Tools;

use App\Actions\CustomFields\DeleteCustomField as DeleteCustomFieldAction;
use App\Mcp\Exceptions\ToolException;
use App\Mcp\Support\Presenter;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('delete_custom_field')]
#[Description('Delete a custom field from a board and clear its value from every task on the board. This cannot be undone. Team admins and owners only. Requires a token with the "manage" ability and confirm=true.')]
#[IsDestructive]
class DeleteCustomField extends ManageTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'board' => $schema->string()->description('Board UUID, slug, or "team-slug/board-slug".')->required(),
            'team' => $schema->string()->description('Team slug or UUID; only needed when a board slug is ambiguous.'),
            'field' => $schema->string()->description('Custom field UUID or name.')->required(),
            'confirm' => $schema->boolean()->description('Must be true to delete.')->required(),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $validated = $request->validate([
            'board' => ['required', 'string', 'max:255'],
            'team' => ['nullable', 'string', 'max:255'],
            'field' => ['required', 'string', 'max:255'],
            'confirm' => ['required', 'boolean'],
        ]);

        if (! $request->boolean('confirm')) {
            throw new ToolException('Not deleted: pass confirm=true to delete the field and clear its values from every task.');
        }

        $board = $this->resolveBoard($user, $validated['board'], $validated['team'] ?? null);
        $this->authorizeFor($user, 'manageCustomFields', $board, 'Only team admins and owners can change a board\'s custom fields.');

        $field = $this->resolveCustomField($board, $validated['field']);
        $summary = ['id' => $field->id, 'name' => $field->name, 'type' => $field->type];

        DeleteCustomFieldAction::run($field);

        return $this->json([
            'deleted' => true,
            'field' => $summary,
            'board' => Presenter::board($board),
        ]);
    }
}
