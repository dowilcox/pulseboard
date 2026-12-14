<?php

namespace App\Mcp\Tools;

use App\Actions\Tasks\DeleteComment as DeleteCommentAction;
use App\Mcp\Exceptions\ToolException;
use App\Mcp\Support\Presenter;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('delete_comment')]
#[Description('Permanently delete a comment together with its replies. This cannot be undone. You can delete your own comments; team admins and owners can delete anyone\'s. Requires a token with the "write" ability and confirm=true.')]
#[IsDestructive]
class DeleteComment extends PulseBoardTool
{
    protected ?string $ability = 'write';

    public function schema(JsonSchema $schema): array
    {
        return [
            'comment' => $schema->string()->description('Comment UUID (from list_comments).')->required(),
            'confirm' => $schema->boolean()->description('Must be true to delete.')->required(),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $request->validate([
            'comment' => ['required', 'string', 'max:255'],
            'confirm' => ['required', 'boolean'],
        ]);

        if (! $request->boolean('confirm')) {
            throw new ToolException('Not deleted: pass confirm=true to delete the comment permanently.');
        }

        $comment = $this->resolveComment($user, $request->get('comment'));
        $task = $comment->task;

        $this->authorizeFor($user, 'delete', $comment, 'Only the comment\'s author or a team admin/owner can delete this comment.');

        $replies = $comment->replies()->count();

        DeleteCommentAction::run($comment);

        return $this->json(Presenter::compact([
            'deleted' => true,
            'comment_id' => $comment->id,
            'replies_deleted' => $replies ?: null,
            'task' => Presenter::relatedTask($task),
        ]));
    }
}
