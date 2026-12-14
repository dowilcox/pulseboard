<?php

namespace App\Mcp\Tools;

use App\Actions\Tasks\UploadAttachment as UploadAttachmentAction;
use App\Mcp\Exceptions\ToolException;
use App\Mcp\Support\Presenter;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileCannotBeAdded;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileIsTooBig;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileUnacceptableForCollection;
use Spatie\MediaLibrary\MediaCollections\Exceptions\MimeTypeNotAllowed;

/**
 * Uploads take the file inline as base64 only. There is deliberately no
 * "upload from URL" option: the server never fetches agent-supplied URLs.
 */
#[Name('upload_attachment')]
#[Description('Attach a file to a task. Send the file inline as base64 in `content_base64` with its `filename` (the extension decides the type). Allowed types and the size limit are the same as in the web UI (see the error message for the list); the size limit is the app\'s attachment limit, at most 20 MB over MCP. Files cannot be fetched from a URL. Requires a token with the "write" ability.')]
class UploadAttachment extends PulseBoardTool
{
    protected ?string $ability = 'write';

    /** Base64 adds a third, and the HTTP request body is capped at 30 MB. */
    public const MCP_MAX_KB = 20480;

    public function schema(JsonSchema $schema): array
    {
        return [
            'task' => $schema->string()->description('Task UUID, or task number together with `board`, or "board-slug#12".')->required(),
            'board' => $schema->string()->description('Board UUID, slug, or "team-slug/board-slug". Required when `task` is a number.'),
            'team' => $schema->string()->description('Team slug or UUID; only needed when a board slug is ambiguous.'),
            'filename' => $schema->string()->max(255)->description('File name with extension, e.g. "screenshot.png" or "notes.md".')->required(),
            'content_base64' => $schema->string()->description('The file\'s bytes, base64-encoded (a "data:<type>;base64," prefix is accepted).')->required(),
        ];
    }

    public static function maxKilobytes(): int
    {
        return min((int) config('uploads.max_size.attachment'), self::MCP_MAX_KB);
    }

    protected function run(Request $request, User $user): Response
    {
        $maxKb = self::maxKilobytes();

        $request->validate([
            'task' => ['required', 'string', 'max:255'],
            'board' => ['nullable', 'string', 'max:255'],
            'team' => ['nullable', 'string', 'max:255'],
            'filename' => ['required', 'string', 'max:255'],
            'content_base64' => ['required', 'string'],
        ]);

        $task = $this->resolveTask($user, $request->get('task'), $request->get('board'), $request->get('team'));
        $this->authorizeFor($user, 'update', $task, 'You are not allowed to change this task.');

        $filename = $this->filename($request->get('filename'));
        $tooLarge = 'The file is too large. Maximum size is '.$this->sizeLabel($maxKb).'.';

        $encoded = preg_replace('/^data:[^,]*;base64,/i', '', (string) $request->get('content_base64'));
        $encoded = preg_replace('/\s+/', '', (string) $encoded);

        // Reject oversized payloads before decoding them.
        if (strlen($encoded) > (int) ceil($maxKb * 1024 / 3) * 4) {
            throw new ToolException($tooLarge);
        }

        $bytes = base64_decode($encoded, true);

        if ($bytes === false || $bytes === '') {
            throw new ToolException('`content_base64` is not valid, non-empty base64.');
        }

        $path = tempnam(sys_get_temp_dir(), 'mcp-upload-');

        try {
            file_put_contents($path, $bytes);
            unset($bytes, $encoded);

            $file = new UploadedFile($path, $filename, null, null, true);

            $this->validateFile($file, $maxKb, $tooLarge);

            try {
                $media = UploadAttachmentAction::run($task, $file, $user);
            } catch (FileIsTooBig) {
                throw new ToolException($tooLarge);
            } catch (MimeTypeNotAllowed|FileUnacceptableForCollection) {
                throw new ToolException('This file type is not supported.');
            } catch (FileCannotBeAdded $e) {
                throw new ToolException('The file could not be uploaded: '.$e->getMessage());
            }
        } finally {
            if (is_file($path)) {
                @unlink($path);
            }
        }

        $task->load('media');
        $attachment = collect($task->attachments)->firstWhere('id', $media->uuid);

        return $this->json([
            'created' => true,
            'attachment' => Presenter::attachment($attachment ?? ['id' => $media->uuid, 'filename' => $filename]),
            'task' => Presenter::relatedTask($task),
        ]);
    }

    /**
     * The same file rules as POST .../attachments (AttachmentController::store).
     */
    private function validateFile(UploadedFile $file, int $maxKb, string $tooLarge): void
    {
        $attachmentTypes = config('uploads.attachment_types');
        $mimeMap = config('uploads.mime_types');
        $allowedTypes = implode(',', $attachmentTypes);
        $allowedMimeTypes = implode(',', array_values(array_unique(array_filter(array_map(
            fn (string $ext) => $mimeMap[$ext] ?? null,
            $attachmentTypes
        )))));

        $validator = Validator::make(['file' => $file], [
            'file' => [
                'required',
                'file',
                "max:{$maxKb}",
                "extensions:{$allowedTypes}",
                "mimetypes:{$allowedMimeTypes}",
            ],
        ], [
            'file.max' => $tooLarge,
            'file.extensions' => 'This file type is not supported. Allowed types: '.$allowedTypes,
            'file.mimetypes' => 'The file contents do not match its extension.',
        ]);

        if ($validator->fails()) {
            throw new ToolException($validator->errors()->first('file'));
        }
    }

    /**
     * Keep only the base name, without path separators or control characters.
     */
    private function filename(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = trim(preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '');

        if ($name === '' || $name === '.' || $name === '..' || ! str_contains($name, '.')) {
            throw new ToolException('`filename` must be a file name with an extension, e.g. "notes.md".');
        }

        return $name;
    }

    private function sizeLabel(int $kilobytes): string
    {
        return $kilobytes >= 1024 ? round($kilobytes / 1024).'MB' : $kilobytes.'KB';
    }
}
