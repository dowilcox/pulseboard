<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Tools\AddFigmaLink;
use App\Mcp\Tools\CreateGitlabBranch;
use App\Mcp\Tools\CreateMergeRequest;
use App\Mcp\Tools\CreateTaskFromTemplate;
use App\Mcp\Tools\DeleteAttachment;
use App\Mcp\Tools\DeleteComment;
use App\Mcp\Tools\DownloadAttachment;
use App\Mcp\Tools\GetTaskIntegrations;
use App\Mcp\Tools\GetTeamStats;
use App\Mcp\Tools\ListAttachments;
use App\Mcp\Tools\ListTemplates;
use App\Mcp\Tools\PulseBoardTool;
use App\Mcp\Tools\SaveTaskAsTemplate;
use App\Mcp\Tools\UpdateComment;
use App\Mcp\Tools\UploadAttachment;
use App\Mcp\Tools\WatchTask;
use App\Models\Activity;
use App\Models\Board;
use App\Models\BoardTemplate;
use App\Models\Column;
use App\Models\Comment;
use App\Models\FigmaConnection;
use App\Models\GitlabConnection;
use App\Models\GitlabProject;
use App\Models\Label;
use App\Models\Task;
use App\Models\TaskFigmaLink;
use App\Models\TaskGitlabRef;
use App\Models\TaskTemplate;
use App\Models\Team;
use App\Models\User;
use App\Notifications\TaskMentionedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Mcp\Server\Testing\TestResponse;
use ReflectionClass;
use Tests\Feature\Mcp\Concerns\InteractsWithMcp;
use Tests\TestCase;

/**
 * Phase 2 read and write tools: team stats, templates, attachments,
 * comments, watching, GitLab and Figma.
 */
class McpContentToolsTest extends TestCase
{
    use InteractsWithMcp;
    use RefreshDatabase;

    /** 1×1 transparent PNG. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    private Team $team;

    private Board $board;

    private Column $todo;

    private Column $done;

    private User $user;

    private User $bob;

    private User $admin;

    private Team $otherTeam;

    private Task $otherTask;

    protected function setUp(): void
    {
        parent::setUp();

        $this->team = Team::factory()->create(['slug' => 'acme']);
        $this->user = $this->memberOf($this->team, 'member', ['name' => 'Alice', 'email' => 'alice@example.test']);
        $this->bob = $this->memberOf($this->team, 'member', ['name' => 'Bob', 'email' => 'bob@example.test']);
        $this->admin = $this->memberOf($this->team, 'admin', ['name' => 'Ada', 'email' => 'ada@example.test']);
        $this->board = Board::factory()->create(['team_id' => $this->team->id, 'slug' => 'roadmap']);
        $this->todo = Column::factory()->create(['board_id' => $this->board->id, 'name' => 'To Do', 'sort_order' => 0]);
        $this->done = Column::factory()->create(['board_id' => $this->board->id, 'name' => 'Done', 'sort_order' => 1, 'is_done_column' => true]);

        $this->otherTeam = Team::factory()->create(['slug' => 'globex']);
        $outsider = $this->memberOf($this->otherTeam, 'owner');
        $otherBoard = Board::factory()->create(['team_id' => $this->otherTeam->id, 'slug' => 'secret']);
        $otherColumn = Column::factory()->create(['board_id' => $otherBoard->id, 'name' => 'To Do']);
        $this->otherTask = $this->makeTask($otherBoard, $otherColumn, $outsider, ['title' => 'Secret plan']);
    }

    private function toolResult(TestResponse $response): array
    {
        return (fn () => $this->response->toArray())->call($response)['result'];
    }

    public function test_new_read_tools_need_no_ability_and_new_write_tools_need_write(): void
    {
        foreach ([GetTeamStats::class, ListTemplates::class, ListAttachments::class, DownloadAttachment::class, GetTaskIntegrations::class] as $class) {
            $this->assertNull((new ReflectionClass($class))->getProperty('ability')->getDefaultValue(), $class);
        }

        $task = $this->makeTask($this->board, $this->todo, $this->user);

        foreach ([
            WatchTask::class, UpdateComment::class, DeleteComment::class, CreateTaskFromTemplate::class,
            SaveTaskAsTemplate::class, UploadAttachment::class, DeleteAttachment::class,
            CreateGitlabBranch::class, CreateMergeRequest::class, AddFigmaLink::class,
        ] as $class) {
            $this->assertTrue(is_subclass_of($class, PulseBoardTool::class));
            $this->assertSame('write', (new ReflectionClass($class))->getProperty('ability')->getDefaultValue(), $class);

            $this->callTool($this->user, $class, ['task' => $task->id, 'board' => 'roadmap', 'comment' => 'x', 'confirm' => true], abilities: ['read'])
                ->assertHasErrors(['"write" ability']);
        }
    }

    public function test_get_team_stats(): void
    {
        $overdue = $this->makeTask($this->board, $this->todo, $this->user, ['title' => 'Late', 'priority' => 'high', 'due_date' => now()->subDays(3), 'effort_estimate' => 3]);
        $overdue->assignees()->attach($this->bob->id, ['assigned_at' => now()]);
        $this->makeTask($this->board, $this->done, $this->user, ['title' => 'Shipped', 'completed_at' => now()->subDay()]);

        $payload = $this->toolJson($this->callTool($this->user, GetTeamStats::class, ['team' => 'acme'], abilities: ['read']));

        $this->assertSame('acme', $payload['team']['slug']);
        $this->assertSame(['Late'], array_column($payload['overdue_tasks'], 'title'));
        $this->assertSame(['Bob'], $payload['overdue_tasks'][0]['assignees']);
        $this->assertSame('roadmap#'.$overdue->task_number, $payload['overdue_tasks'][0]['ref']);
        $this->assertSame(1, $payload['tasks_by_priority']['high']);
        $this->assertSame([['name' => 'Bob', 'open_tasks' => 1, 'total_effort' => 3]], $payload['workload']);
        $this->assertSame(1, array_sum(array_column($payload['velocity'], 'completed')));
        $this->assertEqualsCanonicalizing(['To Do', 'Done'], array_column($payload['tasks_by_column'], 'column'));

        $this->callTool($this->user, GetTeamStats::class, ['team' => 'globex'])
            ->assertHasErrors(['was not found among your teams']);
    }

    public function test_list_templates(): void
    {
        $label = Label::factory()->create(['team_id' => $this->team->id, 'name' => 'Bug']);
        TaskTemplate::factory()->create([
            'team_id' => $this->team->id,
            'name' => 'Bug report',
            'priority' => 'high',
            'label_ids' => [$label->id],
            'description_template' => "## Steps\n\n1. ",
            'checklists' => [['id' => 'c1', 'title' => 'Triage', 'items' => [['id' => 'i1', 'text' => 'Reproduce', 'completed' => false]]]],
            'created_by' => $this->user->id,
        ]);
        TaskTemplate::factory()->create(['team_id' => $this->otherTeam->id, 'name' => 'Secret template', 'created_by' => $this->user->id]);
        BoardTemplate::create(['name' => 'Kanban', 'created_by' => $this->user->id, 'template_data' => ['columns' => [
            ['name' => 'Todo', 'color' => '#000000', 'wip_limit' => null, 'is_done_column' => false],
            ['name' => 'Shipped', 'color' => '#ffffff', 'wip_limit' => 3, 'is_done_column' => true],
        ]]]);
        BoardTemplate::create(['name' => 'Not mine', 'created_by' => $this->bob->id, 'template_data' => ['columns' => []]]);

        $payload = $this->toolJson($this->callTool($this->user, ListTemplates::class, [], abilities: ['read']));

        $this->assertSame(['Bug report'], array_column($payload['task_templates'], 'name'));
        $template = $payload['task_templates'][0];
        $this->assertSame('acme', $template['team']);
        $this->assertSame(['Bug'], $template['labels']);
        $this->assertSame([['title' => 'Triage', 'items' => ['Reproduce']]], $template['checklists']);
        $this->assertStringContainsString('## Steps', $template['description']);

        $this->assertSame(['Kanban'], array_column($payload['board_templates'], 'name'));
        $this->assertSame([['name' => 'Todo'], ['name' => 'Shipped', 'wip_limit' => 3, 'is_done_column' => true]], $payload['board_templates'][0]['columns']);

        $boardsOnly = $this->toolJson($this->callTool($this->user, ListTemplates::class, ['kind' => 'board']));
        $this->assertArrayNotHasKey('task_templates', $boardsOnly);

        $this->callTool($this->user, ListTemplates::class, ['team' => 'globex'])
            ->assertHasErrors(['was not found among your teams']);
    }

    public function test_upload_list_download_and_delete_attachments(): void
    {
        Storage::fake('local');
        $task = $this->makeTask($this->board, $this->todo, $this->user, ['title' => 'Docs']);

        $uploaded = $this->toolJson($this->callTool($this->user, UploadAttachment::class, [
            'task' => 'roadmap#'.$task->task_number,
            'filename' => '../notes.txt',
            'content_base64' => base64_encode("hello from the agent\n"),
        ]));

        $this->assertSame('notes.txt', $uploaded['attachment']['filename']);
        $this->assertSame('Alice', $uploaded['attachment']['uploaded_by']['name']);
        $this->assertTrue(Activity::where('task_id', $task->id)->where('action', 'attachment_added')->where('user_id', $this->user->id)->exists());

        $this->toolJson($this->callTool($this->user, UploadAttachment::class, [
            'task' => $task->id,
            'filename' => 'pixel.png',
            'content_base64' => 'data:image/png;base64,'.self::PNG,
        ]));

        $list = $this->toolJson($this->callTool($this->bob, ListAttachments::class, ['task' => $task->id], abilities: ['read']));
        $this->assertEqualsCanonicalizing(['notes.txt', 'pixel.png'], array_column($list['attachments'], 'filename'));

        // Text comes back as text, by id or by file name.
        $text = $this->toolJson($this->callTool($this->bob, DownloadAttachment::class, ['task' => $task->id, 'attachment' => $uploaded['attachment']['id']], abilities: ['read']));
        $this->assertSame("hello from the agent\n", $text['content']);
        $this->assertSame('notes.txt', $text['attachment']['filename']);

        // Images come back as image content.
        $image = $this->toolResult($this->callTool($this->bob, DownloadAttachment::class, ['task' => $task->id, 'attachment' => 'PIXEL.png'], abilities: ['read']));
        $this->assertSame('image', $image['content'][0]['type']);
        $this->assertSame('image/png', $image['content'][0]['mimeType']);
        $this->assertSame(base64_decode(self::PNG), base64_decode($image['content'][0]['data']));

        $this->callTool($this->user, DownloadAttachment::class, ['task' => $task->id, 'attachment' => 'missing.pdf'])
            ->assertHasErrors(['was not found on this task']);

        $this->callTool($this->user, DeleteAttachment::class, ['task' => $task->id, 'attachment' => 'notes.txt', 'confirm' => false])
            ->assertHasErrors(['confirm=true']);
        $this->toolJson($this->callTool($this->user, DeleteAttachment::class, ['task' => $task->id, 'attachment' => 'notes.txt', 'confirm' => true]));

        $this->assertSame(['pixel.png'], $task->fresh()->getMedia('attachments')->map->getCustomProperty('original_filename')->all());
        $this->assertTrue(Activity::where('task_id', $task->id)->where('action', 'attachment_removed')->exists());
    }

    public function test_upload_applies_the_web_upload_rules(): void
    {
        Storage::fake('local');
        $task = $this->makeTask($this->board, $this->todo, $this->user);

        $this->callTool($this->user, UploadAttachment::class, ['task' => $task->id, 'filename' => 'tool.exe', 'content_base64' => base64_encode('MZ')])
            ->assertHasErrors(['This file type is not supported']);

        $this->callTool($this->user, UploadAttachment::class, ['task' => $task->id, 'filename' => 'fake.png', 'content_base64' => base64_encode("<!DOCTYPE html>\n<html><body><script>alert(1)</script></body></html>\n")])
            ->assertHasErrors(['do not match its extension']);

        $this->callTool($this->user, UploadAttachment::class, ['task' => $task->id, 'filename' => 'notes.txt', 'content_base64' => '***not base64***'])
            ->assertHasErrors(['not valid']);

        // The app's attachment limit applies (here 1 KB) ...
        config(['uploads.max_size.attachment' => 1]);
        $this->callTool($this->user, UploadAttachment::class, ['task' => $task->id, 'filename' => 'big.txt', 'content_base64' => base64_encode(str_repeat('a', 2048))])
            ->assertHasErrors(['too large. Maximum size is 1KB']);

        // ... but never more than the MCP cap.
        config(['uploads.max_size.attachment' => 999999]);
        $this->assertSame(UploadAttachment::MCP_MAX_KB, UploadAttachment::maxKilobytes());

        $this->assertCount(0, $task->fresh()->getMedia('attachments'));

        // Other teams' tasks are not found.
        $this->callTool($this->user, UploadAttachment::class, ['task' => $this->otherTask->id, 'filename' => 'notes.txt', 'content_base64' => base64_encode('x')])
            ->assertHasErrors(['was not found']);
        $this->callTool($this->user, ListAttachments::class, ['task' => $this->otherTask->id])
            ->assertHasErrors(['was not found']);
    }

    public function test_large_downloads_return_a_link_instead(): void
    {
        Storage::fake('local');
        $task = $this->makeTask($this->board, $this->todo, $this->user);
        $task->addMediaFromString(str_repeat('a', 1024 * 1024 + 1))
            ->usingFileName('huge.txt')
            ->withCustomProperties(['original_filename' => 'huge.txt'])
            ->toMediaCollection('attachments');

        $this->callTool($this->user, DownloadAttachment::class, ['task' => $task->id, 'attachment' => 'huge.txt'])
            ->assertHasErrors(['"huge.txt" is 1 MB', '/attachments/']);
    }

    public function test_watch_task_is_idempotent(): void
    {
        $task = $this->makeTask($this->board, $this->todo, $this->user);

        $first = $this->toolJson($this->callTool($this->user, WatchTask::class, ['task' => $task->id]));
        $this->assertSame(['watching' => true, 'changed' => true], array_intersect_key($first, ['watching' => 1, 'changed' => 1]));

        $again = $this->toolJson($this->callTool($this->user, WatchTask::class, ['task' => $task->id, 'watching' => true]));
        $this->assertSame([true, false], [$again['watching'], $again['changed']]);
        $this->assertSame(1, $task->watchers()->count());

        $off = $this->toolJson($this->callTool($this->user, WatchTask::class, ['task' => $task->id, 'watching' => false]));
        $this->assertSame([false, true], [$off['watching'], $off['changed']]);
        $this->assertSame(0, $task->watchers()->count());

        $this->callTool($this->user, WatchTask::class, ['task' => $this->otherTask->id])->assertHasErrors(['was not found']);
    }

    public function test_update_and_delete_comments(): void
    {
        Notification::fake();
        $task = $this->makeTask($this->board, $this->todo, $this->user);
        $mine = Comment::factory()->create(['task_id' => $task->id, 'user_id' => $this->user->id, 'body' => 'First draft']);
        $bobs = Comment::factory()->create(['task_id' => $task->id, 'user_id' => $this->bob->id, 'body' => 'Bob says hi']);
        Comment::factory()->create(['task_id' => $task->id, 'user_id' => $this->bob->id, 'parent_id' => $bobs->id, 'body' => 'Reply']);
        $foreign = Comment::factory()->create(['task_id' => $this->otherTask->id, 'user_id' => $this->otherTask->created_by, 'body' => 'Secret']);

        $payload = $this->toolJson($this->callTool($this->user, UpdateComment::class, [
            'comment' => $mine->id,
            'body' => "Edited <script>x</script>for <@{$this->bob->id}>",
        ]));

        $this->assertStringContainsString('Edited', $payload['comment']['body']);
        $this->assertStringContainsString('@Bob', $payload['comment']['body']);
        $this->assertStringNotContainsString('<script', $mine->fresh()->body);
        Notification::assertSentTo($this->bob, TaskMentionedNotification::class);

        // Only the author can edit.
        $this->callTool($this->admin, UpdateComment::class, ['comment' => $mine->id, 'body' => 'Hijack'])
            ->assertHasErrors(['Only the comment\'s author']);
        $this->callTool($this->user, UpdateComment::class, ['comment' => $mine->id, 'body' => '   '])
            ->assertHasErrors();
        $this->callTool($this->user, UpdateComment::class, ['comment' => $foreign->id, 'body' => 'x'])
            ->assertHasErrors(['was not found']);
        $this->assertSame('Secret', $foreign->fresh()->body);

        // Members cannot delete other people's comments; admins can.
        $this->callTool($this->user, DeleteComment::class, ['comment' => $bobs->id, 'confirm' => true])
            ->assertHasErrors(['author or a team admin/owner']);
        $this->callTool($this->admin, DeleteComment::class, ['comment' => $bobs->id, 'confirm' => false])
            ->assertHasErrors(['confirm=true']);

        $deleted = $this->toolJson($this->callTool($this->admin, DeleteComment::class, ['comment' => $bobs->id, 'confirm' => true]));
        $this->assertSame(1, $deleted['replies_deleted']);
        $this->assertSame(1, Comment::where('task_id', $task->id)->count());

        $this->callTool($this->user, DeleteComment::class, ['comment' => $foreign->id, 'confirm' => true])
            ->assertHasErrors(['was not found']);
        $this->assertNotNull($foreign->fresh());
    }

    public function test_create_task_from_template(): void
    {
        $label = Label::factory()->create(['team_id' => $this->team->id, 'name' => 'Bug']);
        TaskTemplate::factory()->create([
            'team_id' => $this->team->id,
            'name' => 'Bug report',
            'priority' => 'high',
            'label_ids' => [$label->id],
            'checklists' => [['id' => 'c1', 'title' => 'Triage', 'items' => [['id' => 'i1', 'text' => 'Reproduce', 'completed' => false]]]],
            'created_by' => $this->user->id,
        ]);
        TaskTemplate::factory()->create(['team_id' => $this->otherTeam->id, 'name' => 'Foreign', 'created_by' => $this->user->id]);

        $payload = $this->toolJson($this->callTool($this->user, CreateTaskFromTemplate::class, [
            'board' => 'roadmap',
            'template' => 'bug report',
            'title' => 'Login fails',
            'column' => 'Done',
        ]));

        $task = Task::where('title', 'Login fails')->firstOrFail();
        $this->assertSame($this->done->id, $task->column_id);
        $this->assertSame('high', $task->priority);
        $this->assertSame(['Bug'], $task->labels->pluck('name')->all());
        $this->assertSame('Reproduce', $task->checklists[0]['items'][0]['text']);
        $this->assertSame($task->id, $payload['task']['id']);
        $this->assertTrue(Activity::where('task_id', $task->id)->where('action', 'created')->exists());

        $this->callTool($this->user, CreateTaskFromTemplate::class, ['board' => 'roadmap', 'template' => 'Foreign'])
            ->assertHasErrors(['was not found on team "acme"']);
        $this->callTool($this->user, CreateTaskFromTemplate::class, ['board' => 'secret', 'team' => 'globex', 'template' => 'Foreign'])
            ->assertHasErrors(['was not found']);
        $this->assertSame(0, Task::where('board_id', '!=', $this->board->id)->where('title', 'Foreign')->count());
    }

    public function test_save_task_as_template_needs_an_admin(): void
    {
        $label = Label::factory()->create(['team_id' => $this->team->id, 'name' => 'Bug']);
        $task = $this->makeTask($this->board, $this->todo, $this->user, ['priority' => 'urgent', 'effort_estimate' => 3, 'description' => 'Do the thing']);
        $task->labels()->attach($label->id);

        $this->callTool($this->user, SaveTaskAsTemplate::class, ['task' => $task->id, 'name' => 'Nope'])
            ->assertHasErrors(['Only team admins and owners']);

        $payload = $this->toolJson($this->callTool($this->admin, SaveTaskAsTemplate::class, ['task' => $task->id, 'name' => 'Urgent thing']));

        $template = TaskTemplate::where('name', 'Urgent thing')->firstOrFail();
        $this->assertSame($this->team->id, $template->team_id);
        $this->assertSame('urgent', $template->priority);
        $this->assertSame(3, $template->effort_estimate);
        $this->assertSame([$label->id], $template->label_ids);
        $this->assertSame($this->admin->id, $template->created_by);
        $this->assertSame(['Bug'], $payload['template']['labels']);
        $this->assertSame(1, TaskTemplate::count());

        $this->callTool($this->admin, SaveTaskAsTemplate::class, ['task' => $this->otherTask->id, 'name' => 'Steal'])
            ->assertHasErrors(['was not found']);
    }

    public function test_gitlab_integration_tools(): void
    {
        $task = $this->makeTask($this->board, $this->todo, $this->user, ['title' => 'Fix login bug']);

        $this->callTool($this->user, CreateGitlabBranch::class, ['task' => $task->id])
            ->assertHasErrors(['No GitLab project is set']);

        $connection = GitlabConnection::create([
            'team_id' => $this->team->id, 'name' => 'GitLab', 'base_url' => 'https://gitlab.example.com',
            'api_token' => 'token', 'webhook_secret' => 'secret', 'is_active' => true,
        ]);
        $project = GitlabProject::create([
            'gitlab_connection_id' => $connection->id, 'team_id' => $this->team->id, 'gitlab_project_id' => 123,
            'name' => 'Demo', 'path_with_namespace' => 'group/demo', 'default_branch' => 'main',
            'web_url' => 'https://gitlab.example.com/group/demo',
        ]);
        $task->update(['gitlab_project_id' => $project->id]);

        Http::fake([
            'gitlab.example.com/api/v4/projects/123/repository/branches' => Http::response(['name' => 'x'], 201),
            'gitlab.example.com/api/v4/projects/123/merge_requests' => Http::response([
                'iid' => 7, 'title' => "#{$task->task_number}: Fix login bug", 'state' => 'opened',
                'web_url' => 'https://gitlab.example.com/group/demo/-/merge_requests/7', 'author' => ['name' => 'Alice'],
            ], 201),
        ]);

        $branch = $this->toolJson($this->callTool($this->user, CreateGitlabBranch::class, ['task' => $task->id]));
        $this->assertSame("pb-{$task->task_number}-fix-login-bug", $branch['branch']['branch']);
        $this->assertSame('group/demo', $branch['project']['path']);

        $this->callTool($this->user, CreateGitlabBranch::class, ['task' => $task->id])
            ->assertHasErrors(['already exists']);

        $mr = $this->toolJson($this->callTool($this->user, CreateMergeRequest::class, ['task' => $task->id]));
        $this->assertSame(7, $mr['merge_request']['iid']);
        $this->assertSame("pb-{$task->task_number}-fix-login-bug", $mr['merge_request']['branch']);

        $this->callTool($this->user, CreateMergeRequest::class, ['task' => $task->id])
            ->assertHasErrors(['open merge request already exists']);

        $integrations = $this->toolJson($this->callTool($this->bob, GetTaskIntegrations::class, ['task' => $task->id], abilities: ['read']));
        $this->assertSame('group/demo', $integrations['gitlab']['project']['path']);
        $this->assertCount(1, $integrations['gitlab']['branches']);
        $this->assertSame('opened', $integrations['gitlab']['merge_requests'][0]['state']);
        $this->assertSame(2, TaskGitlabRef::where('task_id', $task->id)->count());

        $this->callTool($this->user, GetTaskIntegrations::class, ['task' => $this->otherTask->id])->assertHasErrors(['was not found']);
        $this->callTool($this->user, CreateMergeRequest::class, ['task' => $this->otherTask->id])->assertHasErrors(['was not found']);
    }

    public function test_add_figma_link(): void
    {
        $task = $this->makeTask($this->board, $this->todo, $this->user);
        $url = 'https://www.figma.com/design/abc123XYZ/Design-File';

        $this->callTool($this->user, AddFigmaLink::class, ['task' => $task->id, 'url' => $url])
            ->assertHasErrors(['no active Figma connection']);

        $connection = FigmaConnection::create(['team_id' => $this->team->id, 'name' => 'Design', 'api_token' => 'token', 'is_active' => true]);
        FigmaConnection::create(['team_id' => $this->otherTeam->id, 'name' => 'Theirs', 'api_token' => 'token', 'is_active' => true]);

        Http::fake([
            'api.figma.com/v1/files/abc123XYZ/meta' => Http::response(['file' => [
                'name' => 'Design File', 'thumbnail_url' => 'https://figma-thumbs.example.com/a.png', 'last_modified' => '2026-01-01T00:00:00Z',
            ]]),
        ]);

        $this->callTool($this->user, AddFigmaLink::class, ['task' => $task->id, 'url' => 'https://example.com/not-figma'])
            ->assertHasErrors(['not a valid Figma link']);
        $this->callTool($this->user, AddFigmaLink::class, ['task' => $task->id, 'url' => $url, 'connection' => 'Theirs'])
            ->assertHasErrors(['was not found on this team']);

        $payload = $this->toolJson($this->callTool($this->user, AddFigmaLink::class, ['task' => $task->id, 'url' => $url]));
        $this->assertSame('Design File', $payload['link']['name']);
        $this->assertSame('Design', $payload['link']['connection']);
        $this->assertSame($connection->id, TaskFigmaLink::where('task_id', $task->id)->value('figma_connection_id'));

        FigmaConnection::create(['team_id' => $this->team->id, 'name' => 'Second', 'api_token' => 'token', 'is_active' => true]);
        $this->callTool($this->user, AddFigmaLink::class, ['task' => $task->id, 'url' => $url])
            ->assertHasErrors(['several Figma connections']);

        $integrations = $this->toolJson($this->callTool($this->user, GetTaskIntegrations::class, ['task' => $task->id]));
        $this->assertSame(['Design File'], array_column($integrations['figma']['links'], 'name'));
        $this->assertSame(['Design', 'Second'], array_column($integrations['figma']['connections'], 'name'));

        $this->callTool($this->user, AddFigmaLink::class, ['task' => $this->otherTask->id, 'url' => $url])
            ->assertHasErrors(['was not found']);
    }
}
