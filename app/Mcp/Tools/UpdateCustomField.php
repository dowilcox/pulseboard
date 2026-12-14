<?php

namespace App\Mcp\Tools;

use App\Actions\CustomFields\UpdateCustomField as UpdateCustomFieldAction;
use App\Http\Requests\UpdateCustomFieldRequest;
use App\Mcp\Exceptions\ToolException;
use App\Mcp\Support\CustomFields;
use App\Mcp\Support\Presenter;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('update_custom_field')]
#[Description('Rename a board custom field, toggle whether it shows on cards, or replace a select field\'s options. `options` is the complete new list: options matched by label keep their id, color and task values; to rename an option pass {id, label} with its id from get_board; options left out are removed and cleared from every task. A field\'s type cannot change. Team admins and owners only. Requires a token with the "manage" ability.')]
#[IsIdempotent]
class UpdateCustomField extends ManageTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'board' => $schema->string()->description('Board UUID, slug, or "team-slug/board-slug".')->required(),
            'team' => $schema->string()->description('Team slug or UUID; only needed when a board slug is ambiguous.'),
            'field' => $schema->string()->description('Custom field UUID or current name.')->required(),
            'name' => $schema->string()->max(100)->description('New field name.'),
            'show_on_card' => $schema->boolean()->description('Show the value on board cards.'),
            'options' => $schema->array()->description('Select / multi_select only: the complete new option list, as labels or objects {id, label, color}.'),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $request->validate([
            'board' => ['required', 'string', 'max:255'],
            'team' => ['nullable', 'string', 'max:255'],
            'field' => ['required', 'string', 'max:255'],
            'options' => ['nullable', 'array'],
        ]);

        $board = $this->resolveBoard($user, $request->get('board'), $request->get('team'));
        $this->authorizeFor($user, 'manageCustomFields', $board, 'Only team admins and owners can change a board\'s custom fields.');

        $field = $this->resolveCustomField($board, $request->get('field'));

        $input = array_intersect_key($request->all(), array_flip(['name', 'show_on_card']));

        if (is_array($request->get('options'))) {
            if (! $field->hasOptions()) {
                throw new ToolException("Custom field \"{$field->name}\" is a {$field->type} field and has no options.");
            }

            $input['options'] = CustomFields::optionsInput($request->get('options'), $field);
        }

        if ($input === []) {
            throw new ToolException('Nothing to change: pass name, show_on_card or options.');
        }

        // The REST API's rules (UpdateCustomFieldRequest), with the field's own type.
        $rules = new UpdateCustomFieldRequest;
        $data = validator(['type' => $field->type, ...$input], $rules->rules(), [], $rules->attributes())->validate();

        $field = UpdateCustomFieldAction::run($field, $data);

        return $this->json([
            'updated' => true,
            'field' => CustomFields::definitions(collect([$field]))[0],
            'board' => Presenter::board($board),
        ]);
    }
}
