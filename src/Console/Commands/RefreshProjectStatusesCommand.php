<?php

namespace NextDeveloper\CRM\Console\Commands;

use Illuminate\Console\Command;
use NextDeveloper\CRM\Services\ProjectBoardService;

/**
 * Daily sweep for the Projects board: open project tasks past their due date become delayed, and an
 * in-progress project with a delayed task moves to the at_risk column.
 */
class RefreshProjectStatusesCommand extends Command
{
    protected $signature = 'crm:projects-refresh-status';

    protected $description = 'Marks late project tasks as delayed and moves in-progress projects with late tasks to at_risk.';

    public function handle(): int
    {
        $result = ProjectBoardService::refreshStatuses();

        $this->info("Delayed tasks: {$result['delayed_tasks']}, projects moved to at_risk: {$result['at_risk_projects']}.");

        return self::SUCCESS;
    }
}
