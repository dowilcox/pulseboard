<?php

namespace App\Mcp\Tools;

use App\Actions\CustomFields\ReorderCustomFields as ReorderCustomFieldsAction;
use App\Mcp\Support\CustomFields;
use App\Mcp\Support\Presenter;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('reorder_custom_fields')]
#[Description('Change the order of a board\'s custom fields (on the task page and cards). List fields by name or UUID in the new order; fields you leave out keep their relative order after the listed ones. Team admins and owners only. Requires a token with the "manage" ability.')]
#[IsIdempotent]
class ReorderCustomFields extends ManageTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'board' => $schema->string()->description('Board UUID, slug, or "team-slug/board-slug".')->required(),
            'team' => $schema->string()->description('Team slug or UUID; only needed when a board slug is ambiguous.'),
            'fields' => $schema->array()->items($schema->string())->description('Custom field names or UUIDs, in the new order.')->required(),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $validated = $request->validate([
            'board' => ['required', 'string', 'max:255'],
            'team' => ['nullable', 'string', 'max:255'],
            'fields' => ['required', 'array', 'min:1', 'max:100'],
            'fields.*' => ['required', 'string', 'max:255'],
        ]);

        $board = $this->resolveBoard($user, $validated['board'], $validated['team'] ?? null);
        $this->authorizeFor($user, 'manageCustomFields', $board, 'Only team admins and owners can change a board\'s custom fields.');

        $ids = collect($validated['fields'])->map(fn (string $ref) => $this->resolveCustomField($board, $ref)->id)->all();

        $fields = ReorderCustomFieldsAction::run($board, $ids);

        return $this->json([
            'updated' => true,
            'board' => Presenter::board($board),
            'custom_fields' => CustomFields::definitions($fields),
        ]);
    }
}
