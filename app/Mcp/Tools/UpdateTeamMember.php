<?php

namespace App\Mcp\Tools;

use App\Actions\Teams\UpdateMemberRole;
use App\Mcp\Support\Presenter;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('update_team_member')]
#[Description('Change a team member\'s role: member, admin or owner. Team admins and owners can change members; only owners can change admins or owners or make someone an owner. A team always keeps at least one owner. Requires a token with the "manage" ability.')]
#[IsIdempotent]
class UpdateTeamMember extends ManageTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'team' => $schema->string()->description('Team slug or UUID.')->required(),
            'user' => $schema->string()->description('Member: "me", user UUID or email (see get_board).')->required(),
            'role' => $schema->string()->enum(['member', 'admin', 'owner'])->description('New role.')->required(),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $validated = $request->validate([
            'team' => ['required', 'string', 'max:255'],
            'user' => ['required', 'string', 'max:255'],
            'role' => ['required', 'in:member,admin,owner'],
        ]);

        $team = $this->resolveTeam($user, $validated['team']);
        $this->authorizeFor($user, 'manageMember', $team, 'Only team admins and owners can manage members.');

        [$member, $currentRole] = $this->resolveTeamMember($user, $team, $validated['user']);

        // Only owners can modify admins/owners or grant the owner role.
        if (in_array($currentRole, ['admin', 'owner'], true) || $validated['role'] === 'owner') {
            $this->authorizeFor($user, 'manageAdmin', $team, 'Only team owners can change the role of admins and owners, or make someone an owner.');
        }

        $membership = UpdateMemberRole::run($team, $member, $validated['role']);

        return $this->json([
            'updated' => true,
            'team' => $team->slug,
            'previous_role' => $currentRole,
            'member' => Presenter::member($member, $membership->role),
        ]);
    }
}
