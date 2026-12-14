<?php

namespace App\Mcp\Tools;

use App\Actions\Teams\RemoveTeamMember as RemoveTeamMemberAction;
use App\Mcp\Exceptions\ToolException;
use App\Mcp\Support\Presenter;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('remove_team_member')]
#[Description('Remove a member from a team: they lose access to its boards (their tasks, comments and history stay). Removing one of the team\'s own bot users also deactivates the bot and revokes its tokens. Team admins and owners can remove members; only owners can remove admins or owners, and the last owner cannot be removed. Requires a token with the "manage" ability and confirm=true.')]
#[IsDestructive]
class RemoveTeamMember extends ManageTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'team' => $schema->string()->description('Team slug or UUID.')->required(),
            'user' => $schema->string()->description('Member: "me", user UUID or email (see get_board).')->required(),
            'confirm' => $schema->boolean()->description('Must be true to remove.')->required(),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $validated = $request->validate([
            'team' => ['required', 'string', 'max:255'],
            'user' => ['required', 'string', 'max:255'],
            'confirm' => ['required', 'boolean'],
        ]);

        if (! $request->boolean('confirm')) {
            throw new ToolException('Not removed: pass confirm=true to remove the member from the team.');
        }

        $team = $this->resolveTeam($user, $validated['team']);
        $this->authorizeFor($user, 'manageMember', $team, 'Only team admins and owners can manage members.');

        [$member, $role] = $this->resolveTeamMember($user, $team, $validated['user']);

        // Only owners can remove admins or other owners.
        if (in_array($role, ['admin', 'owner'], true)) {
            $this->authorizeFor($user, 'manageAdmin', $team, 'Only team owners can remove admins and owners.');
        }

        RemoveTeamMemberAction::run($team, $member);

        return $this->json([
            'removed' => true,
            'team' => $team->slug,
            'member' => Presenter::member($member, $role),
        ]);
    }
}
