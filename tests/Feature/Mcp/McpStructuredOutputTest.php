<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Servers\PulseBoardServer;
use App\Mcp\Tools\GetBoard;
use App\Mcp\Tools\GetTask;
use App\Mcp\Tools\ListBoards;
use App\Mcp\Tools\ListComments;
use App\Mcp\Tools\ListTasks;
use App\Mcp\Tools\ListTeams;
use App\Mcp\Tools\MyTasks;
use App\Mcp\Tools\SearchTasks;
use App\Mcp\Tools\WhoAmI;
use App\Models\Board;
use App\Models\BoardCustomField;
use App\Models\Column;
use App\Models\Comment;
use App\Models\FigmaConnection;
use App\Models\GitlabConnection;
use App\Models\GitlabProject;
use App\Models\Label;
use App\Models\Task;
use App\Models\TaskDependency;
use App\Models\TaskFigmaLink;
use App\Models\TaskGitlabRef;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Mcp\Server\Testing\TestResponse;
use Laravel\Mcp\Server\Tool;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Mcp\Concerns\InteractsWithMcp;
use Tests\Feature\Mcp\Concerns\ValidatesJsonSchema;
use Tests\TestCase;

/**
 * Every tool with an outputSchema() is called on data that switches on as
 * many optional fields as possible, and its structuredContent is checked
 * against the schema the server publishes in tools/list.
 */
class McpStructuredOutputTest extends TestCase
{
    use InteractsWithMcp;
    use RefreshDatabase;
    use ValidatesJsonSchema;

    private const STRUCTURED_TOOLS = [
        WhoAmI::class, ListTeams::class, ListBoards::class, GetBoard::class, ListTasks::class,
        GetTask::class, SearchTasks::class, MyTasks::class, ListComments::class,
    ];

    private Team $team;

    private Board $board;

    private Column $todo;

    private Column $done;

    private User $user;

    private Task $task;

    protected function setUp(): void
    {
        parent::setUp();

        $this->team = Team::factory()->create(['slug' => 'acme', 'name' => 'Acme', 'description' => 'The Acme team']);
        $this->user = $this->memberOf($this->team, 'owner', ['name' => 'Alice', 'email' => 'alice@example.test']);
        $bob = $this->memberOf($this->team, 'member', ['name' => 'Bob']);
        $this->memberOf($this->team, 'member', ['name' => 'Robot', 'is_bot' => true]);

        $this->board = Board::factory()->create(['team_id' => $this->team->id, 'slug' => 'roadmap', 'name' => 'Roadmap', 'description' => 'Plans']);
        Board::factory()->create(['team_id' => $this->team->id, 'slug' => 'old', 'name' => 'Old', 'is_archived' => true]);
        $this->todo = Column::factory()->create(['board_id' => $this->board->id, 'name' => 'To Do', 'sort_order' => 0, 'wip_limit' => 5]);
        $this->done = Column::factory()->create(['board_id' => $this->board->id, 'name' => 'Done', 'sort_order' => 1, 'is_done_column' => true]);

        $bug = Label::factory()->create(['team_id' => $this->team->id, 'name' => 'Bug']);

        $field = fn (array $attributes) => BoardCustomField::factory()->create(['board_id' => $this->board->id, ...$attributes]);
        $severity = $field(['name' => 'Severity', 'type' => 'select', 'sort_order' => 0, 'show_on_card' => true, 'options' => [
            ['id' => 'opt-low', 'label' => 'Low', 'color' => '#22c55e'],
            ['id' => 'opt-high', 'label' => 'High', 'color' => '#ef4444'],
        ]]);
        $tags = $field(['name' => 'Tags', 'type' => 'multi_select', 'sort_order' => 1, 'options' => [
            ['id' => 'opt-api', 'label' => 'API'],
            ['label' => 'Legacy option without an id'],
        ]]);
        $points = $field(['name' => 'Points', 'type' => 'number', 'sort_order' => 2]);
        $signedOff = $field(['name' => 'Signed off', 'type' => 'checkbox', 'sort_order' => 3]);
        $customer = $field(['name' => 'Customer', 'type' => 'text', 'sort_order' => 4]);
        $field(['name' => 'Deadline', 'type' => 'date', 'sort_order' => 5]);

        $connection = GitlabConnection::create([
            'team_id' => $this->team->id, 'name' => 'GitLab', 'base_url' => 'https://gitlab.example.com',
            'api_token' => 'token', 'webhook_secret' => 'secret', 'is_active' => true,
        ]);
        $project = GitlabProject::create([
            'gitlab_connection_id' => $connection->id, 'team_id' => $this->team->id, 'gitlab_project_id' => 1,
            'name' => 'web', 'path_with_namespace' => 'group/web', 'default_branch' => 'main',
            'web_url' => 'https://gitlab.example.com/group/web',
        ]);

        $this->task = $this->makeTask($this->board, $this->todo, $this->user, [
            'title' => 'Fix login',
            'description' => '<p>Users <strong>cannot</strong> log in.</p>',
            'priority' => 'high',
            'due_date' => now()->addDays(3)->toDateString(),
            'effort_estimate' => 5,
            'gitlab_project_id' => $project->id,
            'custom_fields' => [
                $severity->id => 'opt-high',
                $tags->id => ['opt-api'],
                $points->id => 3.5,
                $signedOff->id => true,
                $customer->id => 'Globex',
            ],
            'checklists' => [['id' => 'c1', 'title' => 'Steps', 'items' => [
                ['id' => 'i1', 'text' => 'Reproduce', 'completed' => true],
                ['id' => 'i2', 'text' => 'Fix', 'completed' => false],
            ]]],
            'links' => [['id' => 'l1', 'url' => 'https://example.com/spec', 'label' => 'Spec']],
            'recurrence_config' => ['frequency' => 'weekly', 'interval' => 1, 'days_of_week' => [1]],
        ]);
        $this->task->assignees()->attach([$this->user->id, $bob->id], ['assigned_at' => now(), 'assigned_by' => $this->user->id]);
        $this->task->labels()->attach($bug->id);

        $this->makeTask($this->board, $this->todo, $this->user, ['title' => 'Subtask of login', 'parent_task_id' => $this->task->id]);
        $this->makeTask($this->board, $this->done, $this->user, ['title' => 'Finished subtask', 'parent_task_id' => $this->task->id, 'completed_at' => now()]);

        $blocker = $this->makeTask($this->board, $this->todo, $bob, ['title' => 'Login blocker']);
        TaskDependency::create(['task_id' => $this->task->id, 'depends_on_task_id' => $blocker->id, 'created_by' => $this->user->id]);
        $waiting = $this->makeTask($this->board, $this->todo, $bob, ['title' => 'Waits for login']);
        TaskDependency::create(['task_id' => $waiting->id, 'depends_on_task_id' => $this->task->id, 'created_by' => $this->user->id]);

        $comment = Comment::factory()->create(['task_id' => $this->task->id, 'user_id' => $bob->id, 'body' => '<p>Seen on <em>Safari</em></p>']);
        Comment::factory()->create(['task_id' => $this->task->id, 'user_id' => $this->user->id, 'parent_id' => $comment->id, 'body' => '<p>Thanks</p>']);
        Comment::factory()->create(['task_id' => $this->task->id, 'user_id' => $this->user->id, 'body' => '<p>Second</p>']);

        TaskGitlabRef::create(['task_id' => $this->task->id, 'ref_type' => 'branch', 'gitlab_ref' => 'fix-login', 'url' => 'https://gitlab.example.com/b']);
        TaskGitlabRef::create([
            'task_id' => $this->task->id, 'ref_type' => 'merge_request', 'gitlab_iid' => 7, 'gitlab_ref' => 'fix-login',
            'title' => 'Fix login', 'state' => 'opened', 'pipeline_status' => 'success', 'author' => 'bob', 'url' => 'https://gitlab.example.com/mr/7',
        ]);

        $figma = FigmaConnection::create(['team_id' => $this->team->id, 'name' => 'Design', 'api_token' => 'token', 'is_active' => true]);
        TaskFigmaLink::create([
            'task_id' => $this->task->id, 'figma_connection_id' => $figma->id, 'file_key' => 'abc', 'name' => 'Login screen',
            'url' => 'https://www.figma.com/design/abc/Login', 'last_modified_at' => now(),
        ]);

        Storage::fake('local');
        $this->task->addMediaFromString('hello')->usingFileName('notes.txt')->toMediaCollection('attachments');

        $this->makeTask($this->board, $this->done, $this->user, ['title' => 'Old login bug', 'completed_at' => now()->subDay()]);
    }

    public function test_tools_list_publishes_output_schemas_for_the_structured_tools(): void
    {
        Sanctum::actingAs($this->user, ['read']);
        $listed = (fn () => $this->items)->call(PulseBoardServer::tools());
        $published = collect($listed)->keyBy('name');

        foreach (self::STRUCTURED_TOOLS as $class) {
            $tool = app($class);
            $schema = $tool->toArray()['outputSchema'] ?? null;

            $this->assertIsArray($schema, "{$tool->name()} has no outputSchema");
            $this->assertSame('object', $schema['type']);
            $this->assertNotEmpty($schema['required'] ?? [], "{$tool->name()} output schema requires nothing");
            $this->assertSame($schema, $published[$tool->name()]['outputSchema'] ?? null, "tools/list does not publish {$tool->name()}'s schema");
        }

        // Write tools keep plain text output.
        $this->assertArrayNotHasKey('outputSchema', $published['create_task']);
    }

    public function test_the_schema_checker_catches_mismatches(): void
    {
        $schema = app(ListBoards::class)->toArray()['outputSchema'];
        $board = (object) ['id' => 'b', 'slug' => 'b', 'name' => 'B', 'team' => 't', 'url' => 'u', 'open_tasks' => 1, 'total_tasks' => 1];

        $this->assertSame([], $this->schemaErrors($schema, (object) ['boards' => [$board]]));

        $this->assertNotSame([], $this->schemaErrors($schema, (object) ['boards' => [(object) [...(array) $board, 'surprise' => 1]]]));
        $this->assertNotSame([], $this->schemaErrors($schema, (object) ['boards' => [(object) [...(array) $board, 'open_tasks' => '1']]]));
        $this->assertNotSame([], $this->schemaErrors($schema, (object) ['boards' => [(object) array_diff_key((array) $board, ['url' => 1])]]));
        $this->assertNotSame([], $this->schemaErrors($schema, (object) ['boards' => (object) []]));
        $this->assertNotSame([], $this->schemaErrors(['type' => 'object', 'minProperties' => 1], (object) []));
    }

    public function test_whoami(): void
    {
        $this->assertStructured(WhoAmI::class, []);
    }

    public function test_list_teams(): void
    {
        $this->assertStructured(ListTeams::class, []);
    }

    public function test_list_boards_including_archived(): void
    {
        $data = $this->assertStructured(ListBoards::class, ['include_archived' => true]);

        $this->assertContains(true, array_column(array_map(fn ($b) => (array) $b, $data->boards), 'archived'));
    }

    public function test_get_board(): void
    {
        $data = $this->assertStructured(GetBoard::class, ['board' => 'acme/roadmap']);

        $this->assertSame(5, $data->columns[0]->wip_limit);
        $this->assertObjectNotHasProperty('wip_limit', $data->columns[1]);
        $this->assertObjectNotHasProperty('id', $data->custom_fields[1]->options[1]);
        $this->assertTrue(collect($data->members)->contains(fn ($m) => ($m->is_bot ?? false) === true));
    }

    public function test_list_tasks_with_pagination_and_all_statuses(): void
    {
        $first = $this->assertStructured(ListTasks::class, ['board' => 'acme/roadmap', 'status' => 'all', 'limit' => 2]);
        $this->assertTrue($first->has_more);
        $this->assertSame(2, $first->next_offset);

        $all = $this->assertStructured(ListTasks::class, ['board' => 'acme/roadmap', 'status' => 'all', 'limit' => 50]);
        $this->assertFalse($all->has_more);
        $this->assertObjectNotHasProperty('next_offset', $all);

        $login = collect($all->tasks)->firstWhere('title', 'Fix login');
        $this->assertEquals(['completed' => 1, 'total' => 2], (array) $login->subtasks);
        $this->assertSame(3.5, $login->custom_fields->Points);
        $this->assertSame(['API'], $login->custom_fields->Tags);
        $this->assertSame(1, $login->blocked_by_open_tasks);

        $this->assertStructured(ListTasks::class, ['board' => 'acme/roadmap', 'label' => 'Bug', 'status' => 'completed']);
    }

    public function test_get_task_with_every_section(): void
    {
        $data = $this->assertStructured(GetTask::class, ['task' => 'roadmap#'.$this->task->task_number]);

        foreach (['description', 'checklists', 'links', 'recurrence', 'subtasks', 'blocked_by', 'blocking', 'gitlab', 'figma', 'attachments', 'recent_comments'] as $section) {
            $this->assertObjectHasProperty($section, $data->task, "get_task fixture does not exercise \"{$section}\"");
        }

        $this->assertNotEmpty($data->task->recent_comments[1]->replies ?? $data->task->recent_comments[0]->replies);

        // A bare task: only the required fields and a few defaults.
        $bare = $this->makeTask($this->board, $this->todo, $this->user, ['title' => 'Bare']);
        $this->assertStructured(GetTask::class, ['task' => $bare->id, 'comments_limit' => 0]);

        // Subtasks have a parent.
        $this->assertStructured(GetTask::class, ['task' => 'roadmap#'.($this->task->task_number + 1)]);
    }

    public function test_search_tasks(): void
    {
        $data = $this->assertStructured(SearchTasks::class, ['query' => 'login']);
        $this->assertGreaterThan(1, $data->count);

        $none = $this->assertStructured(SearchTasks::class, ['query' => 'no such thing']);
        $this->assertSame([], $none->tasks);
    }

    public function test_my_tasks(): void
    {
        $data = $this->assertStructured(MyTasks::class, ['status' => 'all']);
        $this->assertSame(1, $data->total);

        $this->assertStructured(MyTasks::class, ['status' => 'all', 'limit' => 1, 'offset' => 5]);
    }

    public function test_list_comments_with_replies_and_pagination(): void
    {
        $data = $this->assertStructured(ListComments::class, ['task' => $this->task->id, 'limit' => 1]);
        $this->assertTrue($data->has_more);

        $all = $this->assertStructured(ListComments::class, ['task' => $this->task->id]);
        $this->assertTrue(collect($all->comments)->contains(fn ($c) => ! empty($c->replies)));
    }

    public function test_errors_have_no_structured_content(): void
    {
        $response = $this->callTool($this->user, GetTask::class, ['task' => 'roadmap#999']);
        $response->assertHasErrors(['not found']);

        $result = json_decode($this->rawJson($response), false)->result;
        $this->assertTrue($result->isError);
        $this->assertObjectNotHasProperty('structuredContent', $result);
    }

    /**
     * Call a tool, check that its structured content matches the published
     * schema and that the text block carries exactly the same JSON, then
     * return the structured content (objects as stdClass).
     */
    private function assertStructured(string $class, array $arguments): object
    {
        /** @var Tool $tool */
        $tool = app($class);
        $response = $this->callTool($this->user, $class, $arguments, ['read']);
        $response->assertOk()->assertHasNoErrors();

        $result = json_decode($this->rawJson($response), false, flags: JSON_THROW_ON_ERROR)->result;

        $this->assertObjectHasProperty('structuredContent', $result, "{$tool->name()} returned no structuredContent");
        $this->assertCount(1, $result->content);
        $this->assertSame('text', $result->content[0]->type);
        $this->assertSame(
            json_encode($result->structuredContent, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            $result->content[0]->text,
            'The text block must carry the same JSON as structuredContent',
        );

        $this->assertMatchesSchema($tool->toArray()['outputSchema'], $result->structuredContent, $tool->name());

        return $result->structuredContent;
    }

    private function rawJson(TestResponse $response): string
    {
        return (fn () => $this->response->toJson())->call($response);
    }
}
