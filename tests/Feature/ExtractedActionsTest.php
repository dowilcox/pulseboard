<?php

namespace Tests\Feature;

use App\Actions\Boards\CreateBoardTemplate;
use App\Actions\Boards\CreateBoardTemplateFromBoard;
use App\Actions\Boards\DeleteBoardTemplate;
use App\Actions\Figma\UnlinkFigmaFile;
use App\Actions\Gitlab\RemoveTaskGitlabRef;
use App\Actions\Gitlab\SetTaskGitlabProject;
use App\Actions\Notifications\ClearNotifications;
use App\Actions\Teams\CreateLabel;
use App\Actions\Teams\DeleteLabel;
use App\Actions\Teams\UpdateLabel;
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
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Actions extracted from inline controller logic (labels, task GitLab
 * project and refs, Figma links, board templates, clearing notifications),
 * shared by the web UI, REST API and MCP tools.
 */
class ExtractedActionsTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;

    private Board $board;

    private Task $task;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->team = Team::factory()->create();
        $this->board = Board::factory()->create(['team_id' => $this->team->id, 'name' => 'Roadmap']);
        $column = Column::factory()->create(['board_id' => $this->board->id, 'name' => 'To Do', 'sort_order' => 0, 'color' => '#111111']);
        Column::factory()->create(['board_id' => $this->board->id, 'name' => 'Done', 'sort_order' => 1, 'color' => '#222222', 'is_done_column' => true, 'wip_limit' => null]);
        $this->task = Task::factory()->create([
            'board_id' => $this->board->id,
            'column_id' => $column->id,
            'created_by' => $this->user->id,
            'task_number' => 1,
        ]);
    }

    public function test_label_actions(): void
    {
        $label = CreateLabel::run($this->team, ['name' => 'Bug', 'color' => '#ff0000']);
        $this->assertSame($this->team->id, $label->team_id);

        $this->task->labels()->attach($label->id);

        $updated = UpdateLabel::run($label, ['name' => 'Defect']);
        $this->assertSame(['Defect', '#ff0000'], [$updated->name, $updated->color]);

        DeleteLabel::run($label);
        $this->assertNull(Label::find($label->id));
        $this->assertSame(0, $this->task->labels()->count());
    }

    public function test_set_task_gitlab_project_only_accepts_the_teams_projects(): void
    {
        $project = $this->gitlabProject($this->team);
        $foreign = $this->gitlabProject(Team::factory()->create());

        $task = SetTaskGitlabProject::run($this->task, $project->id);
        $this->assertSame($project->id, $task->gitlab_project_id);
        $this->assertTrue($task->relationLoaded('gitlabProject'));

        try {
            SetTaskGitlabProject::run($this->task, $foreign->id);
            $this->fail('A project of another team must not be accepted.');
        } catch (ModelNotFoundException) {
            $this->assertSame($project->id, $this->task->fresh()->gitlab_project_id);
        }

        $this->assertNull(SetTaskGitlabProject::run($this->task, null)->gitlab_project_id);
    }

    public function test_remove_gitlab_ref_and_unlink_figma_file(): void
    {
        $ref = TaskGitlabRef::create([
            'task_id' => $this->task->id, 'ref_type' => 'branch', 'gitlab_ref' => 'pb-1-x', 'url' => 'https://gitlab.example.com/x',
        ]);
        $connection = FigmaConnection::create(['team_id' => $this->team->id, 'name' => 'Figma', 'api_token' => 't', 'is_active' => true]);
        $link = TaskFigmaLink::create([
            'task_id' => $this->task->id, 'figma_connection_id' => $connection->id, 'file_key' => 'abc', 'name' => 'Design', 'url' => 'https://www.figma.com/design/abc/x',
        ]);

        RemoveTaskGitlabRef::run($ref);
        UnlinkFigmaFile::run($link);

        $this->assertSame(0, $this->task->gitlabRefs()->count());
        $this->assertSame(0, $this->task->figmaLinks()->count());
        $this->assertNotNull($connection->fresh());
    }

    public function test_board_template_actions(): void
    {
        $columns = [['name' => 'A', 'color' => '#000000', 'wip_limit' => null, 'is_done_column' => false]];
        $template = CreateBoardTemplate::run($this->user, ['name' => 'Simple', 'template_data' => ['columns' => $columns]]);
        $this->assertSame([$this->user->id, null], [$template->created_by, $template->description]);

        $fromBoard = CreateBoardTemplateFromBoard::run($this->board, $this->user);
        $this->assertTrue($fromBoard->wasRecentlyCreated);
        $this->assertSame('Roadmap Template', $fromBoard->name);
        $this->assertSame('Created from board "Roadmap"', $fromBoard->description);
        $this->assertSame(['To Do', 'Done'], array_column($fromBoard->template_data['columns'], 'name'));

        // Idempotent while the columns are unchanged.
        $again = CreateBoardTemplateFromBoard::run($this->board, $this->user);
        $this->assertFalse($again->wasRecentlyCreated);
        $this->assertSame($fromBoard->id, $again->id);

        $this->board->columns()->where('name', 'Done')->update(['name' => 'Shipped']);
        $this->assertTrue(CreateBoardTemplateFromBoard::run($this->board, $this->user)->wasRecentlyCreated);

        DeleteBoardTemplate::run($template);
        $this->assertNull(BoardTemplate::find($template->id));
        $this->assertSame(2, BoardTemplate::count());
    }

    public function test_clear_notifications_only_clears_the_users_own(): void
    {
        $other = User::factory()->create();

        foreach ([$this->user, $this->user, $other] as $notifiable) {
            $notifiable->notifications()->create([
                'id' => (string) Str::uuid(),
                'type' => 'test',
                'data' => [],
            ]);
        }

        $this->assertSame(2, ClearNotifications::run($this->user));
        $this->assertSame(0, $this->user->notifications()->count());
        $this->assertSame(1, $other->notifications()->count());
    }

    private function gitlabProject(Team $team): GitlabProject
    {
        $connection = GitlabConnection::create([
            'team_id' => $team->id, 'name' => 'GitLab', 'base_url' => 'https://gitlab.example.com',
            'api_token' => 'token', 'webhook_secret' => 'secret', 'is_active' => true,
        ]);

        return GitlabProject::create([
            'gitlab_connection_id' => $connection->id, 'team_id' => $team->id, 'gitlab_project_id' => random_int(1, 99999),
            'name' => 'Demo', 'path_with_namespace' => 'group/demo', 'default_branch' => 'main',
            'web_url' => 'https://gitlab.example.com/group/demo',
        ]);
    }
}
