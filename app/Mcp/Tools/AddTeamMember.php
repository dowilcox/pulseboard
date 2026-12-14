<?php

namespace App\Mcp\Tools;

use App\Actions\Teams\AddTeamMember as AddTeamMemberAction;
use App\Mcp\Exceptions\ToolException;
use App\Mcp\Support\Presenter;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('add_team_member')]
#[Description('Add an existing PulseBoard user to a team (find them with search_users). Roles: member (default), admin, owner. Team admins and owners can add members and admins; only owners can add owners. The user is not invited or emailed; they simply see the team next time they load PulseBoard. Requires a token with the "manage" ability.')]
class AddTeamMember extends ManageTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'team' => $schema->string()->description('Team slug or UUID.')->required(),
            'user' => $schema->string()->description('User UUID or exact email address (from search_users).')->required(),
            'role' => $schema->string()->enum(['member', 'admin', 'owner'])->description('Role on the team. Default "member".'),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $validated = $request->validate([
            'team' => ['required', 'string', 'max:255'],
            'user' => ['required', 'string', 'max:255'],
            'role' => ['nullable', 'in:member,admin,owner'],
        ]);

        $team = $this->resolveTeam($user, $validated['team']);
        $this->authorizeFor($user, 'manageMember', $team, 'Only team admins and owners can manage members.');

        $role = $validated['role'] ?? 'member';

        // Only owners can add members with the owner role.
        if ($role === 'owner') {
            $this->authorizeFor($user, 'manageAdmin', $team, 'Only team owners can add owners.');
        }

        $ref = trim($validated['user']);
        $newMember = Str::isUuid($ref)
            ? User::query()->find($ref)
            : User::query()->whereRaw('lower(email) = ?', [mb_strtolower($ref)])->first();

        if (! $newMember) {
            throw new ToolException("User \"{$ref}\" was not found. Use search_users to find users by name or email.");
        }

        $membership = AddTeamMemberAction::run($team, $newMember, $role);

        return $this->json([
            'added' => true,
            'team' => $team->slug,
            'member' => Presenter::member($newMember, $membership->role),
        ]);
    }
}
