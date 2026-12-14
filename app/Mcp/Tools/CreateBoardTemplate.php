<?php

namespace App\Mcp\Tools;

use App\Actions\Boards\CreateBoardTemplate as CreateBoardTemplateAction;
use App\Actions\Boards\CreateBoardTemplateFromBoard;
use App\Mcp\Exceptions\ToolException;
use App\Mcp\Support\Presenter;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('create_board_template')]
#[Description('Create a personal board template (a reusable set of columns for create_board). Either pass `board` to copy an existing board\'s columns (named "<board> Template"; repeating it while the columns are unchanged returns the same template), or pass `name` and `columns` to define one. Board templates belong to you, not to a team. Requires a token with the "write" ability.')]
class CreateBoardTemplate extends PulseBoardTool
{
    protected ?string $ability = 'write';

    /** Same default as CreateColumn. */
    private const DEFAULT_COLOR = '#6366f1';

    public function schema(JsonSchema $schema): array
    {
        return [
            'board' => $schema->string()->description('Copy this board\'s columns: board UUID, slug, or "team-slug/board-slug".'),
            'team' => $schema->string()->description('Team slug or UUID; only needed when a board slug is ambiguous.'),
            'name' => $schema->string()->max(255)->description('Template name (with `columns`).'),
            'description' => $schema->string()->description('Template description (with `columns`).'),
            'columns' => $schema->array()->description('Columns in order (with `name`): objects {name, color?, wip_limit?, is_done_column?}, or plain column names. Color defaults to "#6366f1".'),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $request->validate([
            'board' => ['nullable', 'string', 'max:255'],
            'team' => ['nullable', 'string', 'max:255'],
            'columns' => ['nullable', 'array', 'max:50'],
        ]);

        if (filled($request->get('board'))) {
            if (filled($request->get('columns')) || filled($request->get('name'))) {
                throw new ToolException('Pass either `board` (to copy its columns) or `name` and `columns`, not both.');
            }

            $board = $this->resolveBoard($user, $request->get('board'), $request->get('team'));
            $this->authorizeFor($user, 'view', $board, 'You are not allowed to view this board.');

            $template = CreateBoardTemplateFromBoard::run($board, $user);
        } else {
            $columns = collect($request->get('columns') ?? [])->map(fn (mixed $column) => is_array($column)
                ? ['color' => self::DEFAULT_COLOR, 'is_done_column' => false, ...$column]
                : ['name' => is_scalar($column) ? (string) $column : null, 'color' => self::DEFAULT_COLOR, 'is_done_column' => false]
            )->all();

            // The rules of POST /api/v1/templates.
            $data = validator([
                'name' => $request->get('name'),
                'description' => $request->get('description'),
                'template_data' => ['columns' => $columns],
            ], [
                'name' => ['required', 'string', 'max:255'],
                'description' => ['nullable', 'string'],
                'template_data' => ['required', 'array'],
                'template_data.columns' => ['required', 'array', 'min:1'],
                'template_data.columns.*.name' => ['required', 'string'],
                'template_data.columns.*.color' => ['required', 'string'],
                'template_data.columns.*.wip_limit' => ['nullable', 'integer'],
                'template_data.columns.*.is_done_column' => ['required', 'boolean'],
            ], [], [
                'template_data.columns' => 'columns',
                'template_data.columns.*.name' => 'column name',
            ])->validate();

            $template = CreateBoardTemplateAction::run($user, $data);
        }

        return $this->json([
            'created' => $template->wasRecentlyCreated,
            'template' => Presenter::boardTemplate($template->load('creator:id,name')),
        ]);
    }
}
