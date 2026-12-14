<?php

namespace App\Mcp\Tools;

use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('search_users')]
#[Description('Find PulseBoard users who are not yet members of a team, by name or email (at least 2 characters, up to 10 results), to add them with add_team_member. Current members are listed by get_board. Team admins and owners only. Requires a token with the "manage" ability.')]
#[IsReadOnly]
class SearchUsers extends ManageTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'team' => $schema->string()->description('Team slug or UUID the users would join.')->required(),
            'query' => $schema->string()->min(2)->max(255)->description('Part of a name or email address.')->required(),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $validated = $request->validate([
            'team' => ['required', 'string', 'max:255'],
            'query' => ['required', 'string', 'min:2', 'max:255'],
        ]);

        $team = $this->resolveTeam($user, $validated['team']);
        $this->authorizeFor($user, 'manageMember', $team, 'Only team admins and owners can manage members.');

        // Same query as GET /teams/{team}/members/search.
        $query = $validated['query'];

        $users = User::query()
            ->where(fn ($q) => $q->where('name', 'like', "%{$query}%")->orWhere('email', 'like', "%{$query}%"))
            ->whereNotIn('id', $team->members()->pluck('users.id'))
            ->whereNull('deactivated_at')
            ->limit(10)
            ->get(['id', 'name', 'email', 'is_bot']);

        return $this->json([
            'team' => $team->slug,
            'users' => $users->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                ...($u->is_bot ? ['is_bot' => true] : []),
            ])->values()->all(),
        ]);
    }
}
