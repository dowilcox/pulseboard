<?php

namespace App\Mcp\Prompts\Concerns;

use App\Models\Board;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Laravel\Mcp\Server\Completions\CompletionResponse;

/**
 * completion/complete for prompt arguments: `board` completes to
 * "team-slug/board-slug" for the user's active boards and `team` to the
 * user's team slugs. Matching is by prefix of either slug.
 */
trait CompletesArguments
{
    public function complete(string $argument, string $value, array $context): CompletionResponse
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return CompletionResponse::empty();
        }

        $value = mb_strtolower(trim($value));

        $values = match ($argument) {
            'board' => Board::query()
                ->whereIn('team_id', TeamMember::query()->where('user_id', $user->id)->select('team_id'))
                ->active()
                ->with('team:id,slug')
                ->get(['id', 'team_id', 'slug'])
                ->map(fn (Board $board) => $board->team->slug.'/'.$board->slug)
                ->filter(fn (string $ref) => str_starts_with($ref, $value) || str_starts_with(explode('/', $ref, 2)[1], $value))
                ->sort()->values()->all(),
            'team' => $user->teams()->orderBy('slug')->pluck('slug')
                ->filter(fn (string $slug) => str_starts_with($slug, $value))
                ->values()->all(),
            default => [],
        };

        return CompletionResponse::result(array_slice($values, 0, 100));
    }
}
