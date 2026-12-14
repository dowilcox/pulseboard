<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\Presenter;
use App\Models\Task;
use App\Models\User;
use App\Services\TeamStatsService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_team_stats')]
#[Description('Team dashboard statistics across the team\'s active boards: task counts per column and per priority, overdue open tasks (up to 20, oldest due first), open-task workload per assignee, weekly completions over the last 8 weeks (velocity) and average cycle time in days over the last 30 days. Use it for "how is the team doing" or reporting questions; use list_tasks or my_tasks for individual work.')]
#[IsReadOnly]
class GetTeamStats extends PulseBoardTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'team' => $schema->string()->description('Team slug or UUID (see list_teams).')->required(),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $request->validate([
            'team' => ['required', 'string', 'max:255'],
        ]);

        $team = $this->resolveTeam($user, $request->get('team'));
        $this->authorizeFor($user, 'view', $team, 'You are not allowed to view this team.');

        $stats = app(TeamStatsService::class)->stats($team);

        $overdue = $stats['overdue_tasks']->loadMissing('board.team:id,slug');

        return $this->json([
            'team' => Presenter::team($team),
            'tasks_by_column' => collect($stats['tasks_by_column'])->map(fn ($row) => Presenter::compact([
                'column' => $row->column_name,
                'is_done_column' => $row->is_done_column ? true : null,
                'tasks' => (int) $row->count,
            ]))->values()->all(),
            'tasks_by_priority' => collect($stats['tasks_by_priority'])->map(fn ($count) => (int) $count)->all(),
            'overdue_tasks' => $overdue->map(fn (Task $task) => Presenter::compact([
                ...Presenter::relatedTask($task),
                'board' => $task->board?->slug,
                'due_date' => Presenter::date($task->due_date),
                'assignees' => $task->assignees->pluck('name')->values()->all() ?: null,
            ]))->values()->all(),
            'workload' => collect($stats['workload'])->map(fn ($row) => [
                'name' => $row->name,
                'open_tasks' => (int) $row->task_count,
                'total_effort' => (int) $row->total_effort,
            ])->values()->all(),
            'velocity' => $stats['velocity'],
            'average_cycle_time_days' => $stats['cycle_time'],
        ]);
    }
}
