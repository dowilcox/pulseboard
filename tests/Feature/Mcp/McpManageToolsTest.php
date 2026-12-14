<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Servers\PulseBoardServer;
use App\Mcp\Tools\AddTeamMember;
use App\Mcp\Tools\ArchiveBoard;
use App\Mcp\Tools\CreateBoard;
use App\Mcp\Tools\CreateColumn;
use App\Mcp\Tools\CreateCustomField;
use App\Mcp\Tools\DeleteColumn;
use App\Mcp\Tools\DeleteCustomField;
use App\Mcp\Tools\ManageTool;
use App\Mcp\Tools\RemoveTeamMember;
use App\Mcp\Tools\ReorderColumns;
use App\Mcp\Tools\ReorderCustomFields;
use App\Mcp\Tools\SearchUsers;
use App\Mcp\Tools\UpdateBoard;
use App\Mcp\Tools\UpdateColumn;
use App\Mcp\Tools\UpdateCustomField;
use App\Mcp\Tools\UpdateTeamMember;
use App\Models\Board;
use App\Models\BoardCustomField;
use App\Models\BoardTemplate;
use App\Models\Column;
use App\Models\Task;
use App\Models\TaskTemplate;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Mcp\Server\Transport\FakeTransporter;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Mcp\Concerns\InteractsWithMcp;
use Tests\TestCase;

/**
 * The "manage" tier: board, column, custom field and member tools.
 */
class McpManageToolsTest extends TestCase
{
    use InteractsWithMcp;
    use RefreshDatabase;

    private const MANAGE = ['read', 'write', 'manage'];

    private Team $team;

    private Board $board;

    private Column $todo;

    private Column $doing;

    private Column $done;

    private User $owner;

    private User $admin;

    private User $member;

    private Team $otherTeam;

    private Board $otherBoard;

    protected function setUp(): void
    {
        parent::setUp();

        $this->team = Team::factory()->create(['slug' => 'acme']);
        $this->owner = $this->memberOf($this->team, 'owner', ['name' => 'Olivia', 'email' => 'olivia@example.test']);
        $this->admin = $this->memberOf($this->team, 'admin', ['name' => 'Ada', 'email' => 'ada@example.test']);
        $this->member = $this->memberOf($this->team, 'member', ['name' => 'Max', 'email' => 'max@example.test']);
        $this->board = Board::factory()->create(['team_id' => $this->team->id, 'slug' => 'roadmap', 'name' => 'Roadmap']);
        $this->todo = Column::factory()->create(['board_id' => $this->board->id, 'name' => 'To Do', 'sort_order' => 0, 'color' => '#111111']);
        $this->doing = Column::factory()->create(['board_id' => $this->board->id, 'name' => 'Doing', 'sort_order' => 1, 'wip_limit' => 3]);
        $this->done = Column::factory()->create(['board_id' => $this->board->id, 'name' => 'Done', 'sort_order' => 2, 'is_done_column' => true]);

        $this->otherTeam = Team::factory()->create(['slug' => 'globex']);
        $this->memberOf($this->otherTeam, 'owner');
        $this->otherBoard = Board::factory()->create(['team_id' => $this->otherTeam->id, 'slug' => 'secret', 'name' => 'Secret']);
        Column::factory()->create(['board_id' => $this->otherBoard->id, 'name' => 'To Do']);
    }

    private function manage(User $user, string $tool, array $arguments = [])
    {
        return $this->callTool($user, $tool, $arguments, self::MANAGE);
    }

    /**
     * @return list<class-string<ManageTool>>
     */
    private function manageTools(): array
    {
        $tools = (fn () => $this->tools)->call(app(PulseBoardServer::class, ['transport' => new FakeTransporter]));

        return array_values(array_filter($tools, fn (string $tool) => is_subclass_of($tool, ManageTool::class)));
    }

    public function test_manage_tools_are_hidden_without_the_manage_ability(): void
    {
        $tools = $this->manageTools();
        $this->assertCount(17, $tools);

        Sanctum::actingAs($this->owner, ['read', 'write']);
        PulseBoardServer::tools()->assertNotRegistered($tools)->assertRegistered(['App\\Mcp\\Tools\\CreateTask']);

        // Hidden tools cannot be called either, even by a team owner.
        foreach ($tools as $tool) {
            $this->callTool($this->owner, $tool, ['team' => 'acme', 'board' => 'roadmap', 'name' => 'x'], ['read', 'write'])
                ->assertNotRegistered();
        }

        $this->assertSame(1, Board::where('team_id', $this->team->id)->count());

        Sanctum::actingAs($this->owner, self::MANAGE);
        PulseBoardServer::tools()->assertRegistered($tools);
    }

    public function test_tools_list_over_http_depends_on_the_token(): void
    {
        $list = function (array $abilities) {
            $token = $this->owner->createToken('agent', $abilities)->plainTextToken;

            return collect($this->withHeaders([
                'Authorization' => "Bearer {$token}",
                'Accept' => 'application/json, text/event-stream',
                'MCP-Protocol-Version' => '2025-06-18',
            ])->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list', 'params' => (object) []])
                ->assertOk()
                ->json('result.tools'))->keyBy('name');
        };

        $write = $list(['read', 'write']);
        $this->app['auth']->forgetGuards(); // a new request, a new token
        $manage = $list(self::MANAGE);

        $this->assertTrue($write->has('upload_attachment'));
        $this->assertFalse($write->has('create_board'));
        $this->assertFalse($write->has('remove_team_member'));
        $this->assertSame(17, $manage->count() - $write->count());
        $this->assertTrue($manage->has('create_board'));
        $this->assertTrue($manage['delete_column']['annotations']['destructiveHint']);
        $this->assertTrue($manage['search_users']['annotations']['readOnlyHint']);
        $this->assertNotContains('delete_board', $manage->keys()->all());
        $this->assertNotContains('delete_team', $manage->keys()->all());
    }

    public function test_create_board_with_default_columns_or_from_a_template(): void
    {
        // Any member may create a plain board.
        $payload = $this->toolJson($this->manage($this->member, CreateBoard::class, ['team' => 'acme', 'name' => 'Launch Plan', 'description' => 'Q3']));
        $this->assertSame('launch-plan', $payload['board']['slug']);
        $this->assertSame(['To Do', 'In Progress', 'In Review', 'Done'], array_column($payload['columns'], 'name'));

        $template = BoardTemplate::create(['name' => 'Simple', 'created_by' => $this->member->id, 'template_data' => ['columns' => [
            ['name' => 'Backlog', 'color' => '#000000', 'wip_limit' => null, 'is_done_column' => false],
            ['name' => 'Shipped', 'color' => '#ffffff', 'wip_limit' => null, 'is_done_column' => true],
        ]]]);
        BoardTemplate::create(['name' => 'Olivia only', 'created_by' => $this->owner->id, 'template_data' => ['columns' => [['name' => 'A', 'color' => '#000000', 'is_done_column' => false]]]]);

        // A board from a template needs an admin, and the template must be theirs.
        $this->manage($this->member, CreateBoard::class, ['team' => 'acme', 'name' => 'From template', 'template' => 'Simple'])
            ->assertHasErrors(['Only team admins and owners']);
        $this->manage($this->admin, CreateBoard::class, ['team' => 'acme', 'name' => 'From template', 'template' => 'Olivia only'])
            ->assertHasErrors(['was not found among your board templates']);

        TeamMember::where('user_id', $this->member->id)->update(['role' => 'admin']);
        $fromTemplate = $this->toolJson($this->manage($this->member, CreateBoard::class, ['team' => 'acme', 'name' => 'From template', 'template' => $template->id]));
        $this->assertSame(['Backlog', 'Shipped'], array_column($fromTemplate['columns'], 'name'));
        $this->assertTrue($fromTemplate['columns'][1]['is_done_column']);

        $this->manage($this->owner, CreateBoard::class, ['team' => 'globex', 'name' => 'Intrusion'])
            ->assertHasErrors(['was not found among your teams']);
        $this->assertSame(1, Board::where('team_id', $this->otherTeam->id)->count());
    }

    public function test_update_and_archive_board(): void
    {
        $template = TaskTemplate::factory()->create(['team_id' => $this->team->id, 'name' => 'Bug report', 'created_by' => $this->owner->id]);

        $this->manage($this->member, UpdateBoard::class, ['board' => 'roadmap', 'name' => 'Nope'])
            ->assertHasErrors(['Only team admins and owners']);

        $payload = $this->toolJson($this->manage($this->admin, UpdateBoard::class, [
            'board' => 'roadmap',
            'name' => 'Product Roadmap',
            'auto_move_to_done' => true,
            'default_task_template' => 'bug report',
        ]));

        $board = $this->board->fresh();
        $this->assertSame('Product Roadmap', $board->name);
        $this->assertSame('product-roadmap', $board->slug);
        $this->assertTrue($board->setting('auto_move_to_done'));
        $this->assertSame($template->id, $board->default_task_template_id);
        $this->assertSame('product-roadmap', $payload['board']['slug']);

        $this->toolJson($this->manage($this->admin, UpdateBoard::class, ['board' => 'product-roadmap', 'default_task_template' => 'none', 'description' => '']));
        $this->assertNull($this->board->fresh()->default_task_template_id);
        $this->assertNull($this->board->fresh()->description);

        $this->manage($this->admin, UpdateBoard::class, ['board' => 'product-roadmap'])->assertHasErrors(['Nothing to change']);
        $this->manage($this->owner, UpdateBoard::class, ['board' => 'secret', 'team' => 'globex', 'name' => 'Mine'])->assertHasErrors(['was not found']);

        $this->manage($this->member, ArchiveBoard::class, ['board' => 'product-roadmap'])->assertHasErrors(['Only team admins and owners']);
        $archived = $this->toolJson($this->manage($this->admin, ArchiveBoard::class, ['board' => 'product-roadmap']));
        $this->assertTrue($archived['changed']);
        $this->assertTrue($this->board->fresh()->is_archived);
        $again = $this->toolJson($this->manage($this->admin, ArchiveBoard::class, ['board' => 'product-roadmap']));
        $this->assertFalse($again['changed']);

        $this->manage($this->owner, ArchiveBoard::class, ['board' => $this->otherBoard->id])->assertHasErrors(['was not found']);
        $this->assertFalse($this->otherBoard->fresh()->is_archived);
    }

    public function test_create_update_and_reorder_columns(): void
    {
        $this->manage($this->member, CreateColumn::class, ['board' => 'roadmap', 'name' => 'QA'])
            ->assertHasErrors(['Only team admins and owners']);

        $created = $this->toolJson($this->manage($this->admin, CreateColumn::class, ['board' => 'roadmap', 'name' => 'Shipped', 'is_done_column' => true, 'wip_limit' => 5]));
        $this->assertSame('Shipped', $created['column']['name']);
        $this->assertSame(3, $created['column']['position']);
        $this->assertFalse($this->done->fresh()->is_done_column, 'only one done column');

        $this->manage($this->admin, CreateColumn::class, ['board' => 'roadmap', 'name' => 'Bad', 'color' => 'red'])
            ->assertHasErrors(['color']);

        $this->toolJson($this->manage($this->admin, UpdateColumn::class, ['board' => 'roadmap', 'column' => 'doing', 'name' => 'In Progress', 'wip_limit' => null]));
        $this->assertSame('In Progress', $this->doing->fresh()->name);
        $this->assertNull($this->doing->fresh()->wip_limit);

        $this->manage($this->admin, UpdateColumn::class, ['board' => 'roadmap', 'column' => 'Nope', 'name' => 'x'])
            ->assertHasErrors(['Available columns']);
        $this->manage($this->member, UpdateColumn::class, ['board' => 'roadmap', 'column' => 'To Do', 'name' => 'x'])
            ->assertHasErrors(['Only team admins and owners']);

        $this->manage($this->admin, ReorderColumns::class, ['board' => 'roadmap', 'columns' => ['Done', 'To Do']])
            ->assertHasErrors(['List every column of the board exactly once']);

        $reordered = $this->toolJson($this->manage($this->admin, ReorderColumns::class, [
            'board' => 'roadmap',
            'columns' => ['Shipped', 'Done', $this->todo->id, 'In Progress'],
        ]));

        $this->assertSame(['Shipped', 'Done', 'To Do', 'In Progress'], array_column($reordered['columns'], 'name'));
        $this->assertSame('#111111', $this->todo->fresh()->color, 'settings are kept');
        $this->assertTrue(Column::where('board_id', $this->board->id)->where('name', 'Shipped')->value('is_done_column'));
        $this->assertSame(5, Column::where('board_id', $this->board->id)->where('name', 'Shipped')->value('wip_limit'));

        $this->manage($this->owner, CreateColumn::class, ['board' => 'secret', 'team' => 'globex', 'name' => 'x'])
            ->assertHasErrors(['was not found']);
        $this->assertSame(1, Column::where('board_id', $this->otherBoard->id)->count());
    }

    public function test_delete_column_moves_tasks_instead_of_deleting_them(): void
    {
        $a = $this->makeTask($this->board, $this->doing, $this->owner, ['title' => 'A', 'sort_order' => 1]);
        $b = $this->makeTask($this->board, $this->doing, $this->owner, ['title' => 'B', 'sort_order' => 2]);
        $this->makeTask($this->board, $this->done, $this->owner, ['title' => 'Old', 'sort_order' => 1, 'completed_at' => now()]);

        $this->manage($this->member, DeleteColumn::class, ['board' => 'roadmap', 'column' => 'Doing', 'move_tasks_to' => 'Done', 'confirm' => true])
            ->assertHasErrors(['Only team admins and owners']);
        $this->manage($this->admin, DeleteColumn::class, ['board' => 'roadmap', 'column' => 'Doing', 'move_tasks_to' => 'Done', 'confirm' => false])
            ->assertHasErrors(['confirm=true']);
        $this->manage($this->admin, DeleteColumn::class, ['board' => 'roadmap', 'column' => 'Doing', 'confirm' => true])
            ->assertHasErrors(['has 2 tasks', 'move_tasks_to']);
        $this->manage($this->admin, DeleteColumn::class, ['board' => 'roadmap', 'column' => 'Doing', 'move_tasks_to' => 'Doing', 'confirm' => true])
            ->assertHasErrors(['different column']);
        $this->assertNotNull($this->doing->fresh());

        $payload = $this->toolJson($this->manage($this->admin, DeleteColumn::class, ['board' => 'roadmap', 'column' => 'Doing', 'move_tasks_to' => 'Done', 'confirm' => true]));

        $this->assertNull($this->doing->fresh());
        $this->assertSame(2, $payload['tasks_moved']);
        $this->assertSame('Done', $payload['moved_to']);
        $this->assertSame(['Old', 'A', 'B'], Task::where('column_id', $this->done->id)->orderBy('sort_order')->pluck('title')->all());
        $this->assertNotNull($a->fresh()->completed_at, 'moving into the done column completes the task');
        $this->assertNotNull($b->fresh()->completed_at);
        $this->assertSame(3, Task::where('board_id', $this->board->id)->count());

        // An empty column needs no target.
        $this->toolJson($this->manage($this->admin, DeleteColumn::class, ['board' => 'roadmap', 'column' => 'To Do', 'confirm' => true]));
        $this->manage($this->admin, DeleteColumn::class, ['board' => 'roadmap', 'column' => 'Done', 'confirm' => true])
            ->assertHasErrors(['only column']);
        $this->assertSame(3, Task::where('board_id', $this->board->id)->count());

        $this->manage($this->owner, DeleteColumn::class, ['board' => $this->otherBoard->id, 'column' => 'To Do', 'confirm' => true])
            ->assertHasErrors(['was not found']);
    }

    public function test_custom_field_definitions(): void
    {
        $this->manage($this->member, CreateCustomField::class, ['board' => 'roadmap', 'name' => 'Severity', 'type' => 'select', 'options' => ['Low']])
            ->assertHasErrors(['Only team admins and owners']);
        $this->manage($this->admin, CreateCustomField::class, ['board' => 'roadmap', 'name' => 'Severity', 'type' => 'select'])
            ->assertHasErrors(['options']);

        $created = $this->toolJson($this->manage($this->admin, CreateCustomField::class, [
            'board' => 'roadmap',
            'name' => 'Severity',
            'type' => 'select',
            'options' => ['Low', ['label' => 'High', 'color' => '#ff0000']],
            'show_on_card' => true,
        ]));
        $this->assertSame(['Low', 'High'], array_column($created['field']['options'], 'label'));
        $this->toolJson($this->manage($this->admin, CreateCustomField::class, ['board' => 'roadmap', 'name' => 'Points', 'type' => 'number']));

        $this->manage($this->admin, CreateCustomField::class, ['board' => 'roadmap', 'name' => 'severity', 'type' => 'text'])
            ->assertHasErrors(['already has a field named']);

        $field = BoardCustomField::where('board_id', $this->board->id)->where('name', 'Severity')->firstOrFail();
        [$lowId, $highId] = array_column($field->options, 'id');
        $task = $this->makeTask($this->board, $this->todo, $this->owner, ['custom_fields' => [$field->id => $highId]]);
        $lowTask = $this->makeTask($this->board, $this->todo, $this->owner, ['custom_fields' => [$field->id => $lowId]]);

        // Options matched by label keep their id (and task values); left-out options are removed.
        $updated = $this->toolJson($this->manage($this->admin, UpdateCustomField::class, [
            'board' => 'roadmap',
            'field' => 'severity',
            'name' => 'Impact',
            'options' => ['high', 'Critical'],
        ]));
        $field->refresh();
        $this->assertSame('Impact', $field->name);
        $this->assertSame(['high', 'Critical'], array_column($field->options, 'label'), 'the label is stored as sent');
        $this->assertSame($highId, $field->options[0]['id']);
        $this->assertSame('#ff0000', $field->options[0]['color']);
        $this->assertSame($highId, $task->fresh()->custom_fields[$field->id]);
        $this->assertArrayNotHasKey($field->id, $lowTask->fresh()->custom_fields ?? []);
        $this->assertSame('Impact', $updated['field']['name']);

        // Rename an option by id.
        $this->toolJson($this->manage($this->admin, UpdateCustomField::class, [
            'board' => 'roadmap', 'field' => 'Impact', 'options' => [['id' => $highId, 'label' => 'Severe'], 'Critical'],
        ]));
        $this->assertSame(['Severe', 'Critical'], array_column($field->fresh()->options, 'label'));
        $this->assertSame($highId, $task->fresh()->custom_fields[$field->id]);

        $this->manage($this->admin, UpdateCustomField::class, ['board' => 'roadmap', 'field' => 'Points', 'options' => ['x']])
            ->assertHasErrors(['has no options']);

        $order = $this->toolJson($this->manage($this->admin, ReorderCustomFields::class, ['board' => 'roadmap', 'fields' => ['Points']]));
        $this->assertSame(['Points', 'Impact'], array_column($order['custom_fields'], 'name'));

        $this->manage($this->member, DeleteCustomField::class, ['board' => 'roadmap', 'field' => 'Impact', 'confirm' => true])
            ->assertHasErrors(['Only team admins and owners']);
        $this->manage($this->admin, DeleteCustomField::class, ['board' => 'roadmap', 'field' => 'Impact', 'confirm' => false])
            ->assertHasErrors(['confirm=true']);
        $this->toolJson($this->manage($this->admin, DeleteCustomField::class, ['board' => 'roadmap', 'field' => 'Impact', 'confirm' => true]));
        $this->assertNull($field->fresh());
        $this->assertArrayNotHasKey($field->id, $task->fresh()->custom_fields ?? []);

        $this->manage($this->owner, CreateCustomField::class, ['board' => 'secret', 'team' => 'globex', 'name' => 'x', 'type' => 'text'])
            ->assertHasErrors(['was not found']);
        $this->assertSame(0, BoardCustomField::where('board_id', $this->otherBoard->id)->count());
    }

    public function test_member_search_and_add(): void
    {
        $candidate = User::factory()->create(['name' => 'Carla Candidate', 'email' => 'carla@example.test']);
        User::factory()->create(['name' => 'Carl Gone', 'email' => 'carl@example.test', 'deactivated_at' => now()]);

        $this->manage($this->member, SearchUsers::class, ['team' => 'acme', 'query' => 'car'])
            ->assertHasErrors(['Only team admins and owners']);

        $found = $this->toolJson($this->manage($this->admin, SearchUsers::class, ['team' => 'acme', 'query' => 'car']));
        $this->assertSame(['carla@example.test'], array_column($found['users'], 'email'));
        $this->assertSame([], $this->toolJson($this->manage($this->admin, SearchUsers::class, ['team' => 'acme', 'query' => 'olivia']))['users'], 'members are excluded');

        $this->manage($this->member, AddTeamMember::class, ['team' => 'acme', 'user' => $candidate->id])
            ->assertHasErrors(['Only team admins and owners']);
        $this->manage($this->admin, AddTeamMember::class, ['team' => 'acme', 'user' => $candidate->id, 'role' => 'owner'])
            ->assertHasErrors(['Only team owners can add owners']);
        $this->manage($this->admin, AddTeamMember::class, ['team' => 'acme', 'user' => 'nobody@example.test'])
            ->assertHasErrors(['was not found']);

        $added = $this->toolJson($this->manage($this->admin, AddTeamMember::class, ['team' => 'acme', 'user' => 'CARLA@example.test']));
        $this->assertSame('member', $added['member']['role']);
        $this->assertTrue($this->team->hasUser($candidate));

        $this->manage($this->admin, AddTeamMember::class, ['team' => 'acme', 'user' => $candidate->id])
            ->assertHasErrors(['already a member']);

        $this->manage($this->owner, AddTeamMember::class, ['team' => 'globex', 'user' => $candidate->id])
            ->assertHasErrors(['was not found among your teams']);
        $this->assertFalse($this->otherTeam->hasUser($candidate));
    }

    public function test_member_roles_and_removal_follow_team_policies(): void
    {
        $otherAdmin = $this->memberOf($this->team, 'admin', ['email' => 'second-admin@example.test']);

        // Admins manage members, but not other admins or owners.
        $this->manage($this->member, UpdateTeamMember::class, ['team' => 'acme', 'user' => $this->admin->id, 'role' => 'member'])
            ->assertHasErrors(['Only team admins and owners']);
        $this->manage($this->admin, UpdateTeamMember::class, ['team' => 'acme', 'user' => 'second-admin@example.test', 'role' => 'member'])
            ->assertHasErrors(['Only team owners']);
        $this->manage($this->admin, UpdateTeamMember::class, ['team' => 'acme', 'user' => $this->member->id, 'role' => 'owner'])
            ->assertHasErrors(['Only team owners']);

        $promoted = $this->toolJson($this->manage($this->admin, UpdateTeamMember::class, ['team' => 'acme', 'user' => 'max@example.test', 'role' => 'admin']));
        $this->assertSame(['member', 'admin'], [$promoted['previous_role'], $promoted['member']['role']]);

        $this->toolJson($this->manage($this->owner, UpdateTeamMember::class, ['team' => 'acme', 'user' => $otherAdmin->id, 'role' => 'member']));
        $this->assertSame('member', TeamMember::where('user_id', $otherAdmin->id)->value('role'));

        $this->manage($this->owner, UpdateTeamMember::class, ['team' => 'acme', 'user' => 'me', 'role' => 'admin'])
            ->assertHasErrors(['last owner']);

        // Removal.
        $this->manage($this->admin, RemoveTeamMember::class, ['team' => 'acme', 'user' => $otherAdmin->id, 'confirm' => false])
            ->assertHasErrors(['confirm=true']);
        $this->manage($this->admin, RemoveTeamMember::class, ['team' => 'acme', 'user' => $this->member->id, 'confirm' => true])
            ->assertHasErrors(['Only team owners can remove admins']);
        $this->toolJson($this->manage($this->admin, RemoveTeamMember::class, ['team' => 'acme', 'user' => $otherAdmin->id, 'confirm' => true]));
        $this->assertFalse($this->team->hasUser($otherAdmin));

        $this->manage($this->owner, RemoveTeamMember::class, ['team' => 'acme', 'user' => 'me', 'confirm' => true])
            ->assertHasErrors(['last owner']);
        $this->manage($this->owner, RemoveTeamMember::class, ['team' => 'acme', 'user' => 'stranger@example.test', 'confirm' => true])
            ->assertHasErrors(['is not a member of team "acme"']);

        $outsider = TeamMember::where('team_id', $this->otherTeam->id)->value('user_id');
        $this->manage($this->owner, RemoveTeamMember::class, ['team' => 'globex', 'user' => $outsider, 'confirm' => true])
            ->assertHasErrors(['was not found among your teams']);
        $this->assertSame(1, TeamMember::where('team_id', $this->otherTeam->id)->count());
    }
}
