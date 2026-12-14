<?php

namespace App\Mcp\Tools;

use App\Actions\Tasks\UpdateComment as UpdateCommentAction;
use App\Mcp\Exceptions\ToolException;
use App\Mcp\Support\Presenter;
use App\Mcp\Support\RichText;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('update_comment')]
#[Description('Replace the text of one of your own comments (only the author can edit a comment). The body is Markdown; mention team members with <@USER_ID>, and newly mentioned members are notified. Get comment ids from list_comments. Requires a token with the "write" ability.')]
#[IsIdempotent]
class UpdateComment extends PulseBoardTool
{
    protected ?string $ability = 'write';

    public function schema(JsonSchema $schema): array
    {
        return [
            'comment' => $schema->string()->description('Comment UUID (from list_comments).')->required(),
            'body' => $schema->string()->description('New comment text in Markdown. Mention members with <@USER_ID>.')->required(),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $request->validate([
            'comment' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:65535'],
        ]);

        $comment = $this->resolveComment($user, $request->get('comment'));
        $task = $comment->task;

        $this->authorizeFor($user, 'update', $comment, 'Only the comment\'s author can edit it.');

        $body = RichText::fromMarkdown($request->get('body'), $task->board->team);

        if (trim(strip_tags((string) $body)) === '' && ! Str::contains((string) $body, 'data-type="mention"')) {
            throw new ToolException('The comment body is empty. Use delete_comment to remove a comment.');
        }

        $comment = UpdateCommentAction::run($comment, $body)->loadMissing('user:id,name');

        return $this->json([
            'updated' => true,
            'comment' => Presenter::comment($comment, false) + Presenter::compact(['parent_id' => $comment->parent_id]),
            'task' => Presenter::relatedTask($task),
        ]);
    }
}
