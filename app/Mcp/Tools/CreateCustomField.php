<?php

namespace App\Mcp\Tools;

use App\Actions\CustomFields\CreateCustomField as CreateCustomFieldAction;
use App\Http\Requests\StoreCustomFieldRequest;
use App\Mcp\Support\CustomFields;
use App\Mcp\Support\Presenter;
use App\Models\BoardCustomField;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('create_custom_field')]
#[Description('Add a custom field to a board (added after the existing ones). Types: text, number, date, checkbox, url, select, multi_select. Select types need `options`, given as labels (e.g. ["Low", "High"]) or {label, color} objects. Field names are unique per board. Afterwards, tasks take values for it in create_task / update_task `custom_fields`. Team admins and owners only. Requires a token with the "manage" ability.')]
class CreateCustomField extends ManageTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'board' => $schema->string()->description('Board UUID, slug, or "team-slug/board-slug".')->required(),
            'team' => $schema->string()->description('Team slug or UUID; only needed when a board slug is ambiguous.'),
            'name' => $schema->string()->max(100)->description('Field name, unique on the board.')->required(),
            'type' => $schema->string()->enum(BoardCustomField::TYPES)->description('Field type.')->required(),
            'options' => $schema->array()->description('Select / multi_select only: option labels, or objects {label, color} with a hex color.'),
            'show_on_card' => $schema->boolean()->description('Show the value on board cards. Default false.'),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $request->validate([
            'board' => ['required', 'string', 'max:255'],
            'team' => ['nullable', 'string', 'max:255'],
            'type' => ['required', 'string', Rule::in(BoardCustomField::TYPES)],
            'options' => ['nullable', 'array'],
        ]);

        $board = $this->resolveBoard($user, $request->get('board'), $request->get('team'));
        $this->authorizeFor($user, 'manageCustomFields', $board, 'Only team admins and owners can change a board\'s custom fields.');

        $input = array_intersect_key($request->all(), array_flip(['name', 'type', 'show_on_card']));

        if (is_array($request->get('options'))) {
            $input['options'] = CustomFields::optionsInput($request->get('options'));
        }

        // The REST API's rules (StoreCustomFieldRequest), on the resolved input.
        $rules = new StoreCustomFieldRequest;
        $data = validator($input, $rules->rules(), [], $rules->attributes())->validate();

        $field = CreateCustomFieldAction::run($board, $data);

        return $this->json([
            'created' => true,
            'field' => CustomFields::definitions(collect([$field]))[0],
            'board' => Presenter::board($board),
        ]);
    }
}
