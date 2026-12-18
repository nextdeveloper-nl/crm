<?php

namespace NextDeveloper\CRM\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use NextDeveloper\Commons\Common\Cache\CacheHelper;
use NextDeveloper\Commons\Database\GlobalScopes\LimitScope;
use NextDeveloper\Commons\Exceptions\NotAllowedException;
use NextDeveloper\CRM\Database\Models\Projects;
use NextDeveloper\CRM\Database\Models\Tasks;
use NextDeveloper\Flow\Database\Models\Pipelines;
use NextDeveloper\Flow\Database\Models\Stages;
use NextDeveloper\IAM\Database\Models\Users;
use NextDeveloper\IAM\Helpers\UserHelper;

/**
 * The Projects page: a project's plan (task tree + links), its stored roll-up of dates and progress,
 * moving cards between board columns and the at-risk sweep.
 *
 * A task belongs to a project through crm_tasks.object_type = Projects::class and object_id = crm_projects.id;
 * subtasks carry the same object as their parent (see TasksService::create).
 */
class ProjectBoardService
{
    /**
     * The project a task belongs to, or null.
     */
    public static function projectIdOfTask(?int $taskId): ?int
    {
        if (!$taskId) {
            return null;
        }

        $task = DB::table('crm_tasks')->where('id', $taskId)->first(['object_type', 'object_id']);

        return $task && $task->object_type === Projects::class ? (int) $task->object_id : null;
    }

    /**
     * Stores the project's progress (duration-weighted over its top-level tasks) and its dates (earliest start,
     * latest due of its tasks). A project without tasks keeps the dates set by hand.
     */
    public static function rollUp(?int $projectId): void
    {
        if (!$projectId) {
            return;
        }

        $project = DB::table('crm_projects')->where('id', $projectId)->first(['id', 'uuid', 'start_date', 'due_date', 'progress', 'status', 'flow_pipeline_id']);

        if (!$project) {
            return;
        }

        $tasks = DB::table('crm_tasks')
            ->where('object_type', Projects::class)
            ->where('object_id', $projectId)
            ->whereNull('deleted_at')
            ->get(['id', 'crm_task_id', 'start_date', 'due_date', 'progress', 'is_finished']);

        // The transformed project carries task counts: drop it on every task change.
        CacheHelper::deleteKeys('Projects', $project->uuid);

        if ($tasks->isEmpty()) {
            // Without tasks a pipeline project has not started.
            self::storeDerivedStatus($project, 'not_started');

            return;
        }

        $ids = $tasks->pluck('id')->all();

        // Top level inside the project: no parent, or a parent outside the project.
        $topLevel = $tasks
            ->filter(fn ($task) => !$task->crm_task_id || !in_array($task->crm_task_id, $ids, true))
            ->map(fn ($task) => [
                'start_date' => $task->start_date,
                'due_date'   => $task->due_date,
                // A finished task without subtasks counts as done whatever its progress says.
                'progress'   => $task->is_finished ? 100 : $task->progress,
            ])
            ->values()
            ->all();

        $starts = $tasks->pluck('start_date')->filter()->map(fn ($d) => Carbon::parse($d));
        $dues = $tasks->pluck('due_date')->filter()->map(fn ($d) => Carbon::parse($d));

        $rolled = [
            'progress'   => TaskScheduleService::weightedProgress($topLevel),
            'start_date' => $starts->isNotEmpty() ? $starts->min() : $project->start_date,
            'due_date'   => $dues->isNotEmpty() ? $dues->max() : $project->due_date,
        ];

        $isSame = (int) $project->progress === $rolled['progress']
            && self::sameMoment($project->start_date, $rolled['start_date'])
            && self::sameMoment($project->due_date, $rolled['due_date']);

        if (!$isSame) {
            DB::table('crm_projects')->where('id', $projectId)->update($rolled + ['updated_at' => now()]);
        }

        self::storeDerivedStatus($project, self::derivedStatus($project));
    }

    /**
     * The status of a project with a pipeline follows its stages (a won stage = done):
     * done when every task sits in a won stage, at_risk when an open task is delayed, in_progress once any task
     * left the first stage (or is finished), not_started otherwise. Projects without a pipeline keep the
     * status users move by hand.
     */
    public static function derivedStatus(object $project): string
    {
        $cards = DB::table('crm_tasks as t')
            ->join('flow_items as i', function ($join) use ($project) {
                $join->on('i.object_id', '=', 't.id')
                    ->where('i.object_type', 'NextDeveloper\\CRM\\Tasks')
                    ->where('i.flow_pipeline_id', $project->flow_pipeline_id)
                    ->whereNull('i.deleted_at');
            })
            ->join('flow_stages as s', 's.id', '=', 'i.flow_stage_id')
            ->whereNull('t.deleted_at')
            ->get(['t.is_delayed', 't.is_finished', 's.is_won', 's.position']);

        if ($cards->isEmpty()) {
            return 'not_started';
        }

        if ($cards->every(fn ($card) => $card->is_won)) {
            return 'done';
        }

        if ($cards->contains(fn ($card) => $card->is_delayed && !$card->is_won)) {
            return 'at_risk';
        }

        return $cards->contains(fn ($card) => $card->is_won || (int) $card->position > 0) ? 'in_progress' : 'not_started';
    }

    /**
     * Writes the derived status of a project that has a pipeline (and drops its cached payload).
     */
    private static function storeDerivedStatus(object $project, string $status): void
    {
        if (!$project->flow_pipeline_id || $project->status === $status) {
            return;
        }

        DB::table('crm_projects')->where('id', $project->id)->update(['status' => $status, 'updated_at' => now()]);

        CacheHelper::deleteKeys('Projects', $project->uuid);
    }

    /**
     * The project's tasks as a tree (depth-first rows) plus the links among them; the same shape as the
     * project pipelines' Gantt payload (Flow PipelinesService::gantt) so the panel reuses its Gantt chart.
     *
     * @return array{project: array<string, mixed>, tasks: array<int, array<string, mixed>>, dependencies: array<int, array<string, mixed>>}
     */
    public static function plan(string $projectUuid): array
    {
        $project = self::findProject($projectUuid);

        // Tasks the user may not see stay out (AuthorizationScope); the page size limit does not apply.
        $tasks = Tasks::withoutGlobalScope(LimitScope::class)
            ->where('object_type', Projects::class)
            ->where('object_id', $project->id)
            ->get(['id', 'uuid', 'name', 'description', 'start_date', 'due_date', 'progress', 'crm_task_id', 'is_milestone',
                'sort_order', 'estimated_hours', 'priority', 'is_finished', 'is_delayed', 'iam_user_id'])
            ->keyBy('id');

        $assignees = Users::withoutGlobalScopes()
            ->whereIn('id', $tasks->pluck('iam_user_id')->filter()->unique()->values())
            ->get(['id', 'uuid', 'name', 'surname', 'email'])
            ->keyBy('id');

        // The project's pipeline: its stages, and the card (item + stage) of each task.
        $pipeline = $project->flow_pipeline_id
            ? Pipelines::withoutGlobalScopes()->where('id', $project->flow_pipeline_id)->first(['id', 'uuid'])
            : null;

        $stages = $pipeline
            ? Stages::withoutGlobalScopes()->where('flow_pipeline_id', $pipeline->id)->whereNull('deleted_at')
                ->orderBy('position')->get(['id', 'uuid', 'name', 'color', 'is_won', 'is_lost'])
            : collect();

        $stageUuids = $stages->pluck('uuid', 'id');

        $cards = $pipeline
            ? DB::table('flow_items')
                ->where('flow_pipeline_id', $pipeline->id)
                ->where('object_type', 'NextDeveloper\\CRM\\Tasks')
                ->whereNull('deleted_at')
                ->get(['uuid', 'flow_stage_id', 'object_id'])
                ->keyBy('object_id')
            : collect();

        $childrenOf = [];

        foreach ($tasks as $task) {
            $parentKey = $task->crm_task_id && $tasks->has($task->crm_task_id) ? $task->crm_task_id : 0;
            $childrenOf[$parentKey][] = $task;
        }

        foreach ($childrenOf as &$siblings) {
            usort($siblings, fn ($a, $b) => [$a->sort_order, $a->start_date?->getTimestamp() ?? PHP_INT_MAX, $a->name]
                <=> [$b->sort_order, $b->start_date?->getTimestamp() ?? PHP_INT_MAX, $b->name]);
        }
        unset($siblings);

        $rows = [];
        $walk = function (int $parentKey, int $depth) use (&$walk, &$rows, $childrenOf, $tasks, $assignees, $cards, $stageUuids) {
            foreach ($childrenOf[$parentKey] ?? [] as $task) {
                $assignee = $assignees->get($task->iam_user_id);
                $card = $cards->get($task->id);

                $rows[] = [
                    'id'              => $task->uuid,
                    'name'            => $task->name,
                    'description'     => $task->description,
                    'start_date'      => $task->start_date?->toIso8601String(),
                    'due_date'        => $task->due_date?->toIso8601String(),
                    'is_scheduled'    => $task->start_date !== null && $task->due_date !== null,
                    'progress'        => (int) $task->progress,
                    'is_milestone'    => (bool) $task->is_milestone,
                    'sort_order'      => (int) $task->sort_order,
                    'estimated_hours' => $task->estimated_hours,
                    'priority'        => $task->priority,
                    'is_finished'     => (bool) $task->is_finished,
                    'is_delayed'      => (bool) $task->is_delayed,
                    'parent_id'       => $parentKey ? $tasks->get($parentKey)?->uuid : null,
                    'depth'           => $depth,
                    'has_subtasks'    => !empty($childrenOf[$task->id]),
                    // The task's card on the project's pipeline: move it with PATCH /flow/items/{item_id}.
                    'item_id'         => $card?->uuid,
                    'stage_id'        => $card ? $stageUuids->get($card->flow_stage_id) : null,
                    'assignee'        => $assignee ? [
                        'id'       => $assignee->uuid,
                        'fullname' => trim($assignee->name.' '.$assignee->surname) ?: $assignee->email,
                    ] : null,
                ];

                if ($depth < 20) {
                    $walk($task->id, $depth + 1);
                }
            }
        };
        $walk(0, 0);

        $uuidById = $tasks->pluck('uuid', 'id');

        $dependencies = TaskScheduleService::dependenciesAmong($tasks->keys()->all())
            ->map(fn ($link) => [
                'id'             => $link->uuid,
                'predecessor_id' => $uuidById->get($link->predecessor_task_id),
                'successor_id'   => $uuidById->get($link->successor_task_id),
                'type'           => $link->type,
                'lag_days'       => $link->lag_days,
            ])->values()->all();

        return [
            'project'      => [
                'id'         => $project->uuid,
                'name'       => $project->name,
                'status'     => $project->status,
                'progress'   => (int) $project->progress,
                'start_date' => $project->start_date?->toIso8601String(),
                'due_date'   => $project->due_date?->toIso8601String(),
                'flow_pipeline_id' => $pipeline?->uuid,
            ],
            'stages'       => $stages->map(fn ($stage) => [
                'id'      => $stage->uuid,
                'name'    => $stage->name,
                'color'   => $stage->color,
                'is_won'  => (bool) $stage->is_won,
                'is_lost' => (bool) $stage->is_lost,
            ])->values()->all(),
            'tasks'        => $rows,
            'dependencies' => $dependencies,
        ];
    }

    /**
     * What happened on the project, newest first: built from the project and its tasks (created, finished,
     * milestones reached). Status moves are not logged yet.
     *
     * @return array<int, array{type: string, at: string|null, task_id: string|null, title: string, user: string|null}>
     */
    public static function history(string $projectUuid): array
    {
        $project = self::findProject($projectUuid);

        $tasks = Tasks::withoutGlobalScope(LimitScope::class)
            ->where('object_type', Projects::class)
            ->where('object_id', $project->id)
            ->get(['id', 'uuid', 'name', 'is_finished', 'is_milestone', 'created_at', 'updated_at', 'iam_user_id']);

        $userIds = $tasks->pluck('iam_user_id')->push($project->iam_user_id)->filter()->unique()->values();
        $users = Users::withoutGlobalScopes()->whereIn('id', $userIds)->get(['id', 'name', 'surname', 'email'])
            ->mapWithKeys(fn ($user) => [$user->id => trim($user->name.' '.$user->surname) ?: $user->email]);

        $events = [[
            'type'    => 'project_created',
            'at'      => $project->created_at?->toIso8601String(),
            'task_id' => null,
            'title'   => $project->name,
            'user'    => $users->get($project->iam_user_id),
        ]];

        foreach ($tasks as $task) {
            $events[] = [
                'type'    => 'task_created',
                'at'      => $task->created_at?->toIso8601String(),
                'task_id' => $task->uuid,
                'title'   => $task->name,
                'user'    => $users->get($task->iam_user_id),
            ];

            if ($task->is_finished) {
                $events[] = [
                    'type'    => $task->is_milestone ? 'milestone_reached' : 'task_finished',
                    'at'      => $task->updated_at?->toIso8601String(),
                    'task_id' => $task->uuid,
                    'title'   => $task->name,
                    'user'    => $users->get($task->iam_user_id),
                ];
            }
        }

        usort($events, fn ($a, $b) => strcmp((string) $b['at'], (string) $a['at']));

        return array_slice($events, 0, 200);
    }

    /**
     * Moves a card on the board: its column (status) and its place in the column.
     */
    public static function move(string $projectUuid, string $status, ?int $sortOrder): Projects
    {
        $project = self::findProject($projectUuid);

        if (!UserHelper::can('update', $project)) {
            throw new NotAllowedException('You cannot move this project.');
        }

        // The status of a project with a pipeline follows its stages: only the order can be changed by hand.
        if ($project->flow_pipeline_id && $status !== $project->status) {
            throw new NotAllowedException('The status of this project follows its stages. Move its tasks between stages instead.');
        }

        $project->status = $status;

        if ($sortOrder !== null) {
            $project->sort_order = $sortOrder;
        }

        $project->save();

        return $project->fresh();
    }

    /**
     * Marks late open tasks of projects as delayed (and clears the flag once they are rescheduled or finished),
     * and moves in-progress projects with a late task to at_risk.
     *
     * @return array{delayed_tasks: int, at_risk_projects: int}
     */
    public static function refreshStatuses(): array
    {
        $lateTasks = DB::table('crm_tasks')
            ->where('object_type', Projects::class)
            ->whereNull('deleted_at')
            ->where('is_finished', false)
            ->where('is_delayed', false)
            ->whereNotNull('due_date')
            ->where('due_date', '<', now())
            ->pluck('uuid');

        if ($lateTasks->isNotEmpty()) {
            DB::table('crm_tasks')->whereIn('uuid', $lateTasks)->update(['is_delayed' => true, 'updated_at' => now()]);

            // A raw update skips CleanCache: drop the cached API payload of each task.
            foreach ($lateTasks as $uuid) {
                CacheHelper::deleteKeys('Tasks', $uuid);
            }
        }

        $delayedTasks = $lateTasks->count();

        // Rescheduled or finished since: no longer late.
        $onTrack = DB::table('crm_tasks')
            ->where('object_type', Projects::class)
            ->whereNull('deleted_at')
            ->where('is_delayed', true)
            ->where(fn ($query) => $query->where('is_finished', true)->orWhereNull('due_date')->orWhere('due_date', '>=', now()))
            ->pluck('uuid');

        if ($onTrack->isNotEmpty()) {
            DB::table('crm_tasks')->whereIn('uuid', $onTrack)->update(['is_delayed' => false, 'updated_at' => now()]);

            foreach ($onTrack as $uuid) {
                CacheHelper::deleteKeys('Tasks', $uuid);
            }
        }

        // Their projects: the roll-up drops the cached payload (it carries the late-task count) and
        // re-derives the status of projects with a pipeline (at_risk starts and ends with late tasks).
        $changed = $lateTasks->merge($onTrack);

        if ($changed->isNotEmpty()) {
            $projectIds = DB::table('crm_tasks')->whereIn('uuid', $changed)
                ->where('object_type', Projects::class)->distinct()->pluck('object_id');

            foreach ($projectIds as $projectId) {
                self::rollUp((int) $projectId);
            }
        }

        $atRisk = DB::table('crm_projects')
            ->whereNull('deleted_at')
            ->where('status', 'in_progress')
            ->whereExists(fn ($query) => $query->select(DB::raw(1))
                ->from('crm_tasks')
                ->whereColumn('crm_tasks.object_id', 'crm_projects.id')
                ->where('crm_tasks.object_type', Projects::class)
                ->whereNull('crm_tasks.deleted_at')
                ->where('crm_tasks.is_finished', false)
                ->where('crm_tasks.is_delayed', true))
            ->pluck('uuid');

        if ($atRisk->isNotEmpty()) {
            DB::table('crm_projects')->whereIn('uuid', $atRisk)->update(['status' => 'at_risk', 'updated_at' => now()]);

            foreach ($atRisk as $uuid) {
                CacheHelper::deleteKeys('Projects', $uuid);
            }
        }

        return ['delayed_tasks' => $delayedTasks, 'at_risk_projects' => $atRisk->count()];
    }

    /**
     * Task counts per project for the board cards, in one query.
     *
     * @param  array<int, int>  $projectIds
     * @return array<int, array{task_count: int, open_task_count: int, delayed_task_count: int}>
     */
    public static function taskCounts(array $projectIds): array
    {
        if (!$projectIds) {
            return [];
        }

        return DB::table('crm_tasks')
            ->where('object_type', Projects::class)
            ->whereIn('object_id', $projectIds)
            ->whereNull('deleted_at')
            ->groupBy('object_id')
            ->get([
                'object_id',
                DB::raw('count(*) as task_count'),
                DB::raw('count(*) filter (where not is_finished) as open_task_count'),
                DB::raw('count(*) filter (where is_delayed and not is_finished) as delayed_task_count'),
            ])
            ->mapWithKeys(fn ($row) => [(int) $row->object_id => [
                'task_count'         => (int) $row->task_count,
                'open_task_count'    => (int) $row->open_task_count,
                'delayed_task_count' => (int) $row->delayed_task_count,
            ]])
            ->all();
    }

    /**
     * Scoped fetch: a project the user can not see is never returned.
     */
    private static function findProject(string $uuid): Projects
    {
        $project = Projects::where('uuid', $uuid)->first();

        if (!$project) {
            throw new NotAllowedException('We cannot find this project.');
        }

        return $project;
    }

    private static function sameMoment(mixed $current, mixed $next): bool
    {
        if ($current === null || $next === null) {
            return $current === $next;
        }

        return Carbon::parse($current)->equalTo(Carbon::parse($next));
    }
}
