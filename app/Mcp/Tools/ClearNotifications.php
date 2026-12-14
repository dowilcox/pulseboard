<?php

namespace App\Mcp\Tools;

use App\Actions\Notifications\ClearNotifications as ClearNotificationsAction;
use App\Mcp\Exceptions\ToolException;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('clear_notifications')]
#[Description('Delete all of your notifications, read and unread. This cannot be undone; to just mark them as read, use mark_notifications_read. Requires a token with the "write" ability and confirm=true.')]
#[IsDestructive]
class ClearNotifications extends PulseBoardTool
{
    protected ?string $ability = 'write';

    public function schema(JsonSchema $schema): array
    {
        return [
            'confirm' => $schema->boolean()->description('Must be true to delete every notification.')->required(),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $request->validate([
            'confirm' => ['required', 'boolean'],
        ]);

        if (! $request->boolean('confirm')) {
            throw new ToolException('Not cleared: pass confirm=true to delete all of your notifications.');
        }

        return $this->json(['cleared' => ClearNotificationsAction::run($user)]);
    }
}
