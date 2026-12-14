<?php

namespace App\Mcp\Tools;

use App\Actions\Figma\LinkFigmaFile;
use App\Exceptions\FigmaApiException;
use App\Mcp\Exceptions\ToolException;
use App\Mcp\Support\Presenter;
use App\Models\FigmaConnection;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('add_figma_link')]
#[Description('Link a Figma file, page or frame to a task, so the design shows on the task with its name and preview. Pass a figma.com design/file/proto URL; PulseBoard reads the file\'s details through the team\'s Figma connection. If the team has several Figma connections, pass `connection` (see get_task_integrations). Requires a token with the "write" ability.')]
#[IsOpenWorld]
class AddFigmaLink extends PulseBoardTool
{
    protected ?string $ability = 'write';

    public function schema(JsonSchema $schema): array
    {
        return [
            'task' => $schema->string()->description('Task UUID, or task number together with `board`, or "board-slug#12".')->required(),
            'board' => $schema->string()->description('Board UUID, slug, or "team-slug/board-slug". Required when `task` is a number.'),
            'team' => $schema->string()->description('Team slug or UUID; only needed when a board slug is ambiguous.'),
            'url' => $schema->string()->description('Figma URL, e.g. https://www.figma.com/design/<file-key>/<name>?node-id=1-2.')->required(),
            'connection' => $schema->string()->description('Figma connection UUID or name. Default: the team\'s only active connection.'),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $request->validate([
            'task' => ['required', 'string', 'max:255'],
            'board' => ['nullable', 'string', 'max:255'],
            'team' => ['nullable', 'string', 'max:255'],
            'url' => ['required', 'url', 'max:2048'],
            'connection' => ['nullable', 'string', 'max:255'],
        ]);

        $task = $this->resolveTask($user, $request->get('task'), $request->get('board'), $request->get('team'));
        $this->authorizeFor($user, 'update', $task, 'You are not allowed to change this task.');

        $connection = $this->connection($task->board->team->figmaConnections()->where('is_active', true)->get(), $request->get('connection'));

        try {
            $link = LinkFigmaFile::run($task, $connection, $request->get('url'));
        } catch (FigmaApiException $e) {
            Log::warning('Figma file link failed', [
                'task_id' => $task->id,
                'url' => $request->get('url'),
                'error' => $e->getMessage(),
            ]);

            throw new ToolException('Figma rejected the request: '.$e->getMessage());
        }

        return $this->json([
            'created' => true,
            'link' => Presenter::figmaLink($link->load('figmaConnection:id,name')),
            'task' => Presenter::relatedTask($task),
        ]);
    }

    /**
     * @param  Collection<int, FigmaConnection>  $connections  The team's active connections.
     */
    private function connection($connections, mixed $ref): FigmaConnection
    {
        $ref = trim((string) $ref);

        if ($connections->isEmpty()) {
            throw new ToolException('This team has no active Figma connection. A team admin can add one in Team settings → Integrations.');
        }

        if ($ref === '') {
            if ($connections->count() > 1) {
                throw new ToolException('This team has several Figma connections; pass `connection`: '
                    .$connections->pluck('name')->map(fn ($n) => "\"{$n}\"")->implode(', ').'.');
            }

            return $connections->first();
        }

        $connection = Str::isUuid($ref)
            ? $connections->firstWhere('id', $ref)
            : $connections->first(fn (FigmaConnection $c) => mb_strtolower($c->name) === mb_strtolower($ref));

        if (! $connection) {
            throw new ToolException("Figma connection \"{$ref}\" was not found on this team. Active connections: "
                .$connections->pluck('name')->map(fn ($n) => "\"{$n}\"")->implode(', ').'.');
        }

        return $connection;
    }
}
