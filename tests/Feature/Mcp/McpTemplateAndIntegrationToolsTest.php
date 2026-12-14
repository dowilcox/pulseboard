<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Servers\PulseBoardServer;
use App\Mcp\Tools\ClearNotifications;
use App\Mcp\Tools\CreateBoardTemplate;
use App\Mcp\Tools\CreateTaskTemplate;
use App\Mcp\Tools\DeleteBoardTemplate;
use App\Mcp\Tools\DeleteTaskTemplate;
use App\Mcp\Tools\ManageLabels;
use App\Mcp\Tools\RemoveFigmaLink;
use App\Mcp\Tools\RemoveGitlabRef;
use App\Mcp\Tools\SetGitlabProject;
use App\Mcp\Tools\UpdateTeam;
use App\Models\Board;
use App\Models\BoardTemplate;
use App\Models\Column;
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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use ReflectionClass;
use Tests\Feature\Mcp\Concerns\InteractsWithMcp;
use Tests\TestCase;

/**
 * GitLab project / ref and Figma link removal, task and board templates,
 * clearing notifications, and the manage tools for labels and the team.
 */
class McpTemplateAndIntegrationToolsTest extends TestCase
{
    use InteractsWithMcp;
    use RefreshDatabase;

    private const MANAGE = ['read', 'write', 'manage'];

    private Team $team;

    private Board $board;

    private Column $todo;

    private User $member;

    private User $admin;

    private Team $otherTeam;

    private Board $otherBoard;

    private Task $otherTask;

    protected function setUp(): void
    {
        parent::setUp();

        $this->team = Team::factory()->create(['slug' => 'acme', 'name' => 'Acme']);
        $this->member = $this->memberOf($this->team, 'member', ['name' => 'Max', 'email' => 'max@example.test']);
        $this->admin = $this->memberOf($this->team, 'admin', ['name' => 'Ada', 'email' => 'ada@example.test']);
        $this->board = Board::factory()->create(['team_id' => $this->team->id, 'slug' => 'roadmap', 'name' => 'Roadmap']);
        $this->todo = Column::factory()->create(['board_id' => $this->board->id, 'name' => 'To Do', 'sort_order' => 0, 'color' => '#111111']);
        Column::factory()->create(['board_id' => $this->board->id, 'name' => 'Done', 'sort_order' => 1, 'color' => '#222222', 'is_done_column' => true]);

        $this->otherTeam = Team::factory()->create(['slug' => 'globex']);
        $outsider = $this->memberOf($this->otherTeam, 'owner');
        $this->otherBoard = Board::factory()->create(['team_id' => $this->otherTeam->id, 'slug' => 'secret', 'name' => 'Secret']);
        $otherColumn = Column::factory()->create(['board_id' => $this->otherBoard->id, 'name' => 'To Do']);
        $this->otherTask = $this->makeTask($this->otherBoard, $otherColumn, $outsider);
    }

    private function project(Team $team, string $path, int $gitlabId): GitlabProject
    {
        $connection = GitlabConnection::create([
            'team_id' => $team->id, 'name' => 'GitLab '.$gitlabId, 'base_url' => 'https://gitlab.example.com',
            'api_token' => 'token', 'webhook_secret' => 'secret', 'is_active' => true,
        ]);

        return GitlabProject::create([
            'gitlab_connection_id' => $connection->id, 'team_id' => $team->id, 'gitlab_project_id' => $gitlabId,
            'name' => Str::afterLast($path, '/'), 'path_with_namespace' => $path, 'default_branch' => 'main',
            'web_url' => 'https://gitlab.example.com/'.$path,
        ]);
    }

    public function test_abilities_of_the_new_tools(): void
    {
        foreach ([SetGitlabProject::class, RemoveGitlabRef::class, RemoveFigmaLink::class, CreateTaskTemplate::class, DeleteTaskTemplate::class, CreateBoardTemplate::class, DeleteBoardTemplate::class, ClearNotifications::class] as $tool) {
            $this->assertSame('write', (new ReflectionClass($tool))->getProperty('ability')->getDefaultValue(), $tool);
            $this->callTool($this->admin, $tool, ['team' => 'acme', 'confirm' => true], ['read'])->assertHasErrors(['"write" ability']);
        }

        foreach ([ManageLabels::class, UpdateTeam::class] as $tool) {
            $this->assertSame('manage', (new ReflectionClass($tool))->getProperty('ability')->getDefaultValue(), $tool);
            $this->callTool($this->admin, $tool, ['team' => 'acme', 'action' => 'create', 'name' => 'x', 'color' => '#000000'], ['read', 'write'])
                ->assertNotRegistered();
        }

        Sanctum::actingAs($this->admin, ['read', 'write']);
        PulseBoardServer::tools()->assertNotRegistered([ManageLabels::class, UpdateTeam::class])->assertRegistered([SetGitlabProject::class, ClearNotifications::class]);

        $this->assertSame(0, Label::count());
        $this->assertSame('Acme', $this->team->fresh()->name);
    }

    public function test_set_gitlab_project(): void
    {
        $task = $this->makeTask($this->board, $this->todo, $this->member);
        $web = $this->project($this->team, 'group/web', 1);
        $this->project($this->team, 'group/api', 2);
        $foreign = $this->project($this->otherTeam, 'other/secret', 3);

        $payload = $this->toolJson($this->callTool($this->member, SetGitlabProject::class, ['task' => $task->id, 'project' => 'group/web']));
        $this->assertSame($web->id, $task->fresh()->gitlab_project_id);
        $this->assertSame('group/web', $payload['project']['path']);
        $this->assertSame(['group/api', 'group/web'], array_column($payload['available_projects'], 'path'));

        $this->callTool($this->member, SetGitlabProject::class, ['task' => $task->id, 'project' => $foreign->id])
            ->assertHasErrors(['is not linked to this team', 'group/api']);
        $this->assertSame($web->id, $task->fresh()->gitlab_project_id);

        $cleared = $this->toolJson($this->callTool($this->member, SetGitlabProject::class, ['task' => $task->id, 'project' => 'none']));
        $this->assertNull($cleared['project']);
        $this->assertNull($task->fresh()->gitlab_project_id);

        $this->callTool($this->member, SetGitlabProject::class, ['task' => $this->otherTask->id, 'project' => 'none'])
            ->assertHasErrors(['was not found']);
    }

    public function test_remove_gitlab_ref_and_figma_link(): void
    {
        $task = $this->makeTask($this->board, $this->todo, $this->member);
        TaskGitlabRef::create(['task_id' => $task->id, 'ref_type' => 'branch', 'gitlab_ref' => 'pb-1-x', 'url' => 'https://gitlab.example.com/b']);
        TaskGitlabRef::create(['task_id' => $task->id, 'ref_type' => 'merge_request', 'gitlab_iid' => 7, 'gitlab_ref' => 'pb-1-x', 'state' => 'opened', 'url' => 'https://gitlab.example.com/mr/7']);
        $foreignRef = TaskGitlabRef::create(['task_id' => $this->otherTask->id, 'ref_type' => 'branch', 'gitlab_ref' => 'secret', 'url' => 'https://gitlab.example.com/s']);

        $this->callTool($this->member, RemoveGitlabRef::class, ['task' => $task->id, 'ref' => 'pb-1-x', 'confirm' => false])
            ->assertHasErrors(['confirm=true']);
        $this->callTool($this->member, RemoveGitlabRef::class, ['task' => $task->id, 'ref' => $foreignRef->id, 'confirm' => true])
            ->assertHasErrors(['is not linked to this task']);

        $this->toolJson($this->callTool($this->member, RemoveGitlabRef::class, ['task' => $task->id, 'ref' => '!7', 'confirm' => true]));
        $this->toolJson($this->callTool($this->member, RemoveGitlabRef::class, ['task' => $task->id, 'ref' => 'pb-1-x', 'confirm' => true]));
        $this->assertSame(0, $task->gitlabRefs()->count());
        $this->assertNotNull($foreignRef->fresh());

        $connection = FigmaConnection::create(['team_id' => $this->team->id, 'name' => 'Design', 'api_token' => 't', 'is_active' => true]);
        $url = 'https://www.figma.com/design/abc/Home';
        TaskFigmaLink::create(['task_id' => $task->id, 'figma_connection_id' => $connection->id, 'file_key' => 'abc', 'name' => 'Home', 'url' => $url]);
        $second = TaskFigmaLink::create(['task_id' => $task->id, 'figma_connection_id' => $connection->id, 'file_key' => 'def', 'name' => 'Checkout', 'url' => 'https://www.figma.com/design/def/Checkout']);

        $this->callTool($this->member, RemoveFigmaLink::class, ['task' => $task->id, 'link' => $url, 'confirm' => false])
            ->assertHasErrors(['confirm=true']);
        $this->toolJson($this->callTool($this->member, RemoveFigmaLink::class, ['task' => $task->id, 'link' => $url, 'confirm' => true]));
        $this->toolJson($this->callTool($this->member, RemoveFigmaLink::class, ['task' => $task->id, 'link' => $second->id, 'confirm' => true]));
        $this->assertSame(0, $task->figmaLinks()->count());

        $this->callTool($this->member, RemoveFigmaLink::class, ['task' => $this->otherTask->id, 'link' => 'x', 'confirm' => true])
            ->assertHasErrors(['was not found']);
    }

    public function test_task_templates(): void
    {
        Label::factory()->create(['team_id' => $this->team->id, 'name' => 'Bug']);

        $this->callTool($this->member, CreateTaskTemplate::class, ['team' => 'acme', 'name' => 'Nope'])
            ->assertHasErrors(['Only team admins and owners']);

        $payload = $this->toolJson($this->callTool($this->admin, CreateTaskTemplate::class, [
            'team' => 'acme',
            'name' => 'Bug report',
            'description' => "## Steps\n\nAsk <@{$this->member->id}>",
            'priority' => 'high',
            'labels' => ['bug'],
            'checklist' => ['Reproduce', 'Fix'],
        ]));

        $template = TaskTemplate::where('name', 'Bug report')->firstOrFail();
        $this->assertSame($this->team->id, $template->team_id);
        $this->assertSame('high', $template->priority);
        $this->assertStringContainsString('data-type="mention"', $template->description_template);
        $this->assertSame(['Reproduce', 'Fix'], array_column($template->checklists[0]['items'], 'text'));
        $this->assertSame(['Bug'], $payload['template']['labels']);

        $this->callTool($this->admin, CreateTaskTemplate::class, ['team' => 'acme', 'name' => 'x', 'labels' => ['Missing']])
            ->assertHasErrors(['Unknown labels']);
        $this->callTool($this->admin, CreateTaskTemplate::class, ['team' => 'globex', 'name' => 'Intrusion'])
            ->assertHasErrors(['was not found among your teams']);

        TaskTemplate::factory()->create(['team_id' => $this->otherTeam->id, 'name' => 'Theirs']);

        $this->callTool($this->member, DeleteTaskTemplate::class, ['team' => 'acme', 'template' => 'Bug report', 'confirm' => true])
            ->assertHasErrors(['Only team admins and owners']);
        $this->callTool($this->admin, DeleteTaskTemplate::class, ['team' => 'acme', 'template' => 'Bug report', 'confirm' => false])
            ->assertHasErrors(['confirm=true']);
        $this->callTool($this->admin, DeleteTaskTemplate::class, ['team' => 'acme', 'template' => 'Theirs', 'confirm' => true])
            ->assertHasErrors(['was not found on team "acme"']);

        $this->toolJson($this->callTool($this->admin, DeleteTaskTemplate::class, ['team' => 'acme', 'template' => 'bug report', 'confirm' => true]));
        $this->assertSame(['Theirs'], TaskTemplate::pluck('name')->all());
    }

    public function test_board_templates(): void
    {
        // Any member, from columns (names or objects) ...
        $payload = $this->toolJson($this->callTool($this->member, CreateBoardTemplate::class, [
            'name' => 'Simple',
            'columns' => ['Backlog', ['name' => 'Shipped', 'color' => '#22c55e', 'is_done_column' => true, 'wip_limit' => 4]],
        ]));
        $this->assertTrue($payload['created']);
        $template = BoardTemplate::where('name', 'Simple')->firstOrFail();
        $this->assertSame($this->member->id, $template->created_by);
        $this->assertEquals([
            ['color' => '#6366f1', 'is_done_column' => false, 'name' => 'Backlog'],
            ['color' => '#22c55e', 'is_done_column' => true, 'name' => 'Shipped', 'wip_limit' => 4],
        ], $template->template_data['columns']);

        $this->callTool($this->member, CreateBoardTemplate::class, ['name' => 'Empty', 'columns' => []])
            ->assertHasErrors(['columns']);
        $this->callTool($this->member, CreateBoardTemplate::class, ['board' => 'roadmap', 'name' => 'Both'])
            ->assertHasErrors(['not both']);

        // ... or from a board, idempotently.
        $fromBoard = $this->toolJson($this->callTool($this->member, CreateBoardTemplate::class, ['board' => 'roadmap']));
        $this->assertTrue($fromBoard['created']);
        $this->assertSame('Roadmap Template', $fromBoard['template']['name']);
        $this->assertSame(['To Do', 'Done'], array_column($fromBoard['template']['columns'], 'name'));
        $again = $this->toolJson($this->callTool($this->member, CreateBoardTemplate::class, ['board' => 'roadmap']));
        $this->assertFalse($again['created']);
        $this->assertSame($fromBoard['template']['id'], $again['template']['id']);

        $this->callTool($this->member, CreateBoardTemplate::class, ['board' => 'secret', 'team' => 'globex'])
            ->assertHasErrors(['was not found']);
        $this->assertSame(2, BoardTemplate::count());

        // Only your own templates can be deleted (app admins: anyone's).
        $this->callTool($this->admin, DeleteBoardTemplate::class, ['template' => 'Simple', 'confirm' => true])
            ->assertHasErrors(['was not found among your board templates']);
        $this->callTool($this->member, DeleteBoardTemplate::class, ['template' => 'Simple', 'confirm' => false])
            ->assertHasErrors(['confirm=true']);
        $this->toolJson($this->callTool($this->member, DeleteBoardTemplate::class, ['template' => 'Simple', 'confirm' => true]));
        $this->assertNull($template->fresh());

        $appAdmin = User::factory()->create(['is_admin' => true]);
        $this->toolJson($this->callTool($appAdmin, DeleteBoardTemplate::class, ['template' => 'Roadmap Template', 'confirm' => true]));
        $this->assertSame(0, BoardTemplate::count());
    }

    public function test_clear_notifications_clears_only_your_own(): void
    {
        foreach ([$this->member, $this->member, $this->admin] as $user) {
            $user->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'test', 'data' => []]);
        }

        $this->callTool($this->member, ClearNotifications::class, ['confirm' => false])->assertHasErrors(['confirm=true']);
        $this->assertSame(2, $this->member->notifications()->count());

        $payload = $this->toolJson($this->callTool($this->member, ClearNotifications::class, ['confirm' => true]));
        $this->assertSame(2, $payload['cleared']);
        $this->assertSame(0, $this->member->notifications()->count());
        $this->assertSame(1, $this->admin->notifications()->count());
    }

    public function test_manage_labels(): void
    {
        $task = $this->makeTask($this->board, $this->todo, $this->member);
        Label::factory()->create(['team_id' => $this->otherTeam->id, 'name' => 'Theirs']);

        $this->callTool($this->member, ManageLabels::class, ['team' => 'acme', 'action' => 'create', 'name' => 'Bug', 'color' => '#ff0000'], self::MANAGE)
            ->assertHasErrors(['Only team admins and owners']);
        $this->callTool($this->admin, ManageLabels::class, ['team' => 'acme', 'action' => 'create', 'name' => 'Bug', 'color' => 'red'], self::MANAGE)
            ->assertHasErrors(['color']);

        $created = $this->toolJson($this->callTool($this->admin, ManageLabels::class, ['team' => 'acme', 'action' => 'create', 'name' => 'Bug', 'color' => '#ff0000'], self::MANAGE));
        $label = Label::findOrFail($created['label']['id']);
        $this->assertSame($this->team->id, $label->team_id);
        $task->labels()->attach($label->id);

        $this->toolJson($this->callTool($this->admin, ManageLabels::class, ['team' => 'acme', 'action' => 'update', 'label' => 'bug', 'name' => 'Defect'], self::MANAGE));
        $this->assertSame(['Defect', '#ff0000'], [$label->fresh()->name, $label->fresh()->color]);

        $this->callTool($this->admin, ManageLabels::class, ['team' => 'acme', 'action' => 'update', 'label' => 'Theirs', 'name' => 'Mine'], self::MANAGE)
            ->assertHasErrors(['was not found on team "acme"']);
        $this->callTool($this->admin, ManageLabels::class, ['team' => 'acme', 'action' => 'delete', 'label' => 'Defect'], self::MANAGE)
            ->assertHasErrors(['confirm=true']);

        $deleted = $this->toolJson($this->callTool($this->admin, ManageLabels::class, ['team' => 'acme', 'action' => 'delete', 'label' => 'Defect', 'confirm' => true], self::MANAGE));
        $this->assertSame(1, $deleted['removed_from_tasks']);
        $this->assertNull($label->fresh());
        $this->assertSame(0, $task->labels()->count());

        $this->callTool($this->admin, ManageLabels::class, ['team' => 'globex', 'action' => 'delete', 'label' => 'Theirs', 'confirm' => true], self::MANAGE)
            ->assertHasErrors(['was not found among your teams']);
        $this->assertSame(1, Label::where('team_id', $this->otherTeam->id)->count());
    }

    public function test_update_team(): void
    {
        $this->callTool($this->member, UpdateTeam::class, ['team' => 'acme', 'name' => 'Nope'], self::MANAGE)
            ->assertHasErrors(['Only team admins and owners']);

        $payload = $this->toolJson($this->callTool($this->admin, UpdateTeam::class, ['team' => 'acme', 'name' => 'Acme Labs', 'description' => 'R&D'], self::MANAGE));
        $team = $this->team->fresh();
        $this->assertSame(['Acme Labs', 'acme-labs', 'R&D'], [$team->name, $team->slug, $team->description]);
        $this->assertSame('acme-labs', $payload['team']['slug']);
        $this->assertSame('acme', $payload['previous_slug']);

        $this->toolJson($this->callTool($this->admin, UpdateTeam::class, ['team' => 'acme-labs', 'description' => ''], self::MANAGE));
        $this->assertNull($this->team->fresh()->description);

        $this->callTool($this->admin, UpdateTeam::class, ['team' => 'acme-labs'], self::MANAGE)->assertHasErrors(['Nothing to change']);
        $this->callTool($this->admin, UpdateTeam::class, ['team' => 'globex', 'name' => 'Owned'], self::MANAGE)
            ->assertHasErrors(['was not found among your teams']);
        $this->assertSame('globex', $this->otherTeam->fresh()->slug);
    }
}
