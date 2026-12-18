<?php

namespace NextDeveloper\CRM\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use NextDeveloper\CRM\Services\ProjectBoardService;
use NextDeveloper\CRM\Services\ProjectsService;
use NextDeveloper\Flow\Database\Models\Stages;
use NextDeveloper\Flow\Services\ItemsService;
use NextDeveloper\IAM\Database\Models\Accounts;
use NextDeveloper\IAM\Database\Models\Users;
use NextDeveloper\IAM\Helpers\UserHelper;

/**
 * Gives every project that has no pipeline one (a project is a flow pipeline with its own stages) and puts its
 * tasks on the pipeline: a finished task goes to the won stage, a started one (progress > 0) to the second stage
 * and the rest to the first. The project status is then derived from the stages. Safe to run again.
 */
class BackfillProjectPipelinesCommand extends Command
{
    protected $signature = 'crm:projects-backfill-pipelines
        {--project= : Only this project (uuid)}
        {--dry-run : Only count what would change}';

    protected $description = 'Creates a flow pipeline for projects without one and places their tasks on its stages.';

    public function handle(): int
    {
        $projects = DB::table('crm_projects')
            ->whereNull('deleted_at')
            ->whereNull('flow_pipeline_id')
            ->when($this->option('project'), fn ($query, $uuid) => $query->where('uuid', $uuid))
            ->orderBy('id')
            ->get(['id', 'uuid', 'name', 'iam_user_id', 'iam_account_id']);

        $this->info("Projects without a pipeline: {$projects->count()}");

        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }

        $done = 0;

        foreach ($projects as $row) {
            try {
                $this->backfill($row);
                $done++;
            } catch (\Throwable $e) {
                $this->error("Project {$row->uuid} skipped: {$e->getMessage()}");
            }
        }

        $this->info("Backfilled: {$done}");

        return self::SUCCESS;
    }

    /**
     * Runs as the project's own user and account, so the pipeline and its cards belong to the tenant.
     */
    private function backfill(object $row): void
    {
        $user = Users::withoutGlobalScopes()->where('id', $row->iam_user_id)->firstOrFail();
        $account = Accounts::withoutGlobalScopes()->where('id', $row->iam_account_id)->firstOrFail();

        UserHelper::setCurrentUserAndAccount($user, $account);

        $pipeline = ProjectsService::provisionFlow(null, $row->name);

        DB::table('crm_projects')->where('id', $row->id)->update(['flow_pipeline_id' => $pipeline->id, 'updated_at' => now()]);

        $project = \NextDeveloper\CRM\Database\Models\Projects::withoutGlobalScopes()->where('id', $row->id)->first();
        ProjectsService::linkFlowPipelineToProject($project);

        $stages = Stages::withoutGlobalScopes()->where('flow_pipeline_id', $pipeline->id)->orderBy('position')->get();
        $first = $stages->first();
        $started = $stages->get(1) ?? $first;
        $won = $stages->firstWhere('is_won', true) ?? $stages->last();

        $tasks = DB::table('crm_tasks')
            ->where('object_type', \NextDeveloper\CRM\Database\Models\Projects::class)
            ->where('object_id', $row->id)
            ->whereNull('deleted_at')
            ->get(['uuid', 'progress', 'is_finished']);

        foreach ($tasks as $task) {
            $stage = $task->is_finished ? $won : ((int) $task->progress > 0 ? $started : $first);

            ItemsService::create([
                'flow_pipeline_id' => $pipeline->uuid,
                'flow_stage_id'    => $stage->uuid,
                'object_type'      => 'NextDeveloper\CRM\Tasks',
                'object_id'        => $task->uuid,
                'position'         => 0,
            ]);
        }

        // Status and progress now follow the stages.
        ProjectBoardService::rollUp((int) $row->id);

        $this->line("{$row->uuid} {$row->name}: pipeline {$pipeline->uuid}, {$tasks->count()} tasks");
    }
}
