<?php

namespace App\Mcp\Tools;

use App\Actions\Tasks\DeleteAttachment as DeleteAttachmentAction;
use App\Mcp\Exceptions\ToolException;
use App\Mcp\Support\Presenter;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('delete_attachment')]
#[Description('Permanently delete a file attached to a task. This cannot be undone. Requires a token with the "write" ability and confirm=true.')]
#[IsDestructive]
class DeleteAttachment extends PulseBoardTool
{
    protected ?string $ability = 'write';

    public function schema(JsonSchema $schema): array
    {
        return [
            'task' => $schema->string()->description('Task UUID, or task number together with `board`, or "board-slug#12".')->required(),
            'board' => $schema->string()->description('Board UUID, slug, or "team-slug/board-slug". Required when `task` is a number.'),
            'team' => $schema->string()->description('Team slug or UUID; only needed when a board slug is ambiguous.'),
            'attachment' => $schema->string()->description('Attachment id (from list_attachments) or exact file name.')->required(),
            'confirm' => $schema->boolean()->description('Must be true to delete.')->required(),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $request->validate([
            'task' => ['required', 'string', 'max:255'],
            'board' => ['nullable', 'string', 'max:255'],
            'team' => ['nullable', 'string', 'max:255'],
            'attachment' => ['required', 'string', 'max:255'],
            'confirm' => ['required', 'boolean'],
        ]);

        if (! $request->boolean('confirm')) {
            throw new ToolException('Not deleted: pass confirm=true to delete the attachment permanently.');
        }

        $task = $this->resolveTask($user, $request->get('task'), $request->get('board'), $request->get('team'));
        $this->authorizeFor($user, 'update', $task, 'You are not allowed to change this task.');

        $media = $this->resolveAttachment($task, $request->get('attachment'));
        $filename = (string) $media->getCustomProperty('original_filename', $media->file_name);
        $id = $media->uuid;

        DeleteAttachmentAction::run($media);

        return $this->json([
            'deleted' => true,
            'attachment' => ['id' => $id, 'filename' => $filename],
            'task' => Presenter::relatedTask($task),
        ]);
    }
}
