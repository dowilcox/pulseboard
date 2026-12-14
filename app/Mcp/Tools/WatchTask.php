<?php

namespace App\Mcp\Tools;

use App\Actions\Tasks\ToggleTaskWatch;
use App\Mcp\Support\Presenter;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('watch_task')]
#[Description('Watch a task (get notified about its changes and comments) or stop watching it with watching=false. Idempotent: setting the state it already has changes nothing. Requires a token with the "write" ability.')]
#[IsIdempotent]
class WatchTask extends PulseBoardTool
{
    protected ?string $ability = 'write';

    public function schema(JsonSchema $schema): array
    {
        return [
            'task' => $schema->string()->description('Task UUID, or task number together with `board`, or "board-slug#12".')->required(),
            'board' => $schema->string()->description('Board UUID, slug, or "team-slug/board-slug". Required when `task` is a number.'),
            'team' => $schema->string()->description('Team slug or UUID; only needed when a board slug is ambiguous.'),
            'watching' => $schema->boolean()->description('true to watch (default), false to stop watching.'),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $request->validate([
            'task' => ['required', 'string', 'max:255'],
            'board' => ['nullable', 'string', 'max:255'],
            'team' => ['nullable', 'string', 'max:255'],
            'watching' => ['nullable', 'boolean'],
        ]);

        $task = $this->resolveTask($user, $request->get('task'), $request->get('board'), $request->get('team'));
        $this->authorizeFor($user, 'view', $task, 'You are not allowed to watch this task.');

        $target = $request->get('watching') === null ? true : $request->boolean('watching');
        $watching = $task->watchers()->where('users.id', $user->id)->exists();
        $changed = $watching !== $target;

        // Same as PATCH .../watch with an explicit state: only toggle when it differs.
        if ($changed) {
            $watching = ToggleTaskWatch::run($task, $user);
        }

        return $this->json([
            'watching' => $watching,
            'changed' => $changed,
            'task' => Presenter::relatedTask($task),
        ]);
    }
}
