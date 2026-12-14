<?php

namespace App\Mcp\Tools;

use App\Actions\Teams\UpdateTeam as UpdateTeamAction;
use App\Mcp\Exceptions\ToolException;
use App\Mcp\Support\Presenter;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('update_team')]
#[Description('Rename a team or change its description. Renaming also changes the team\'s URL slug, so links and identifiers that use the old slug stop working (the response has the new slug). Teams cannot be created or deleted over MCP. Team admins and owners only. Requires a token with the "manage" ability.')]
#[IsIdempotent]
class UpdateTeam extends ManageTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'team' => $schema->string()->description('Team slug or UUID.')->required(),
            'name' => $schema->string()->max(255)->description('New team name.'),
            'description' => $schema->string()->max(1000)->description('New description; an empty string clears it.'),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        // Same rules as UpdateTeamRequest, without the free-form `settings`.
        $validated = $request->validate([
            'team' => ['required', 'string', 'max:255'],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $team = $this->resolveTeam($user, $validated['team']);
        $this->authorizeFor($user, 'update', $team, 'Only team admins and owners can change team settings.');

        $data = [];

        if (array_key_exists('name', $validated)) {
            $data['name'] = $validated['name'];
        }

        if (array_key_exists('description', $request->all())) {
            $data['description'] = filled($validated['description'] ?? null) ? $validated['description'] : null;
        }

        if ($data === []) {
            throw new ToolException('Nothing to change: pass name and/or description.');
        }

        $previousSlug = $team->slug;
        $team = UpdateTeamAction::run($team, $data);

        return $this->json(Presenter::compact([
            'updated' => true,
            'team' => Presenter::team($team),
            'previous_slug' => $team->slug !== $previousSlug ? $previousSlug : null,
        ]));
    }
}
