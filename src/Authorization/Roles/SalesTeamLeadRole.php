<?php

namespace NextDeveloper\CRM\Authorization\Roles;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use NextDeveloper\CRM\Database\Models\AccountManagers;
use NextDeveloper\CRM\Helpers\PipelineAccessHelper;
use NextDeveloper\CRM\Services\SalesTeamsService;
use NextDeveloper\IAM\Database\Models\Users;
use NextDeveloper\IAM\Helpers\UserHelper;

/**
 * Sales team lead: between senior-sales-person (140) and sales-manager (120).
 *
 * Sees and works on its own records plus the records of the members of the CRM sales teams it leads
 * (SalesTeamsService::getTeamMemberIds). Everything outside the team stays invisible, and the manager only actions
 * (RequiresSalesManager: enable/disable account and service) are NOT granted. A team lead with no team behaves like
 * a senior sales person.
 */
class SalesTeamLeadRole extends SeniorSalesPersonRole
{
    public const NAME = 'sales-team-lead';

    public const LEVEL = 135;

    public const DESCRIPTION = 'Sales Team Lead: sees and works on the records of the sales team it leads and can reassign opportunities inside the team.';

    // Tables whose own-records scope widens to the team (the others keep the sales person scope).
    private const TEAM_OWNED_TABLES = [
        'crm_opportunities',
        'crm_opportunities_perspective',
        'crm_tasks',
        'crm_quotes',
        'crm_quotes_perspective',
    ];

    public function getLevel(): int
    {
        return self::LEVEL;
    }

    public function getDescription(): string
    {
        return self::DESCRIPTION;
    }

    public function getName(): string
    {
        return self::NAME;
    }

    /**
     * Ids of the iam users whose records the lead can work on: the lead and the members of the teams it leads.
     *
     * @return int[]
     */
    private function teamUserIds(): array
    {
        return SalesTeamsService::getTeamMemberIds(
            (int) UserHelper::me()->id,
            (int) UserHelper::currentAccount()->id
        );
    }

    /**
     * Row scope: team members' records instead of only own ones. Everything else is the sales person scope.
     */
    public function apply(Builder $builder, Model $model)
    {
        $table = $model->getTable();

        // Accounts managed by the lead or by anybody in the team (soft deleted manager rows do not count).
        if ($table == 'crm_accounts_perspective' || $table == 'crm_accounts') {
            $ids = implode(',', $this->teamUserIds());

            // ... plus the customers of the deals on the pipelines the lead is assigned to (leo4#1544).
            $builder->where(function (Builder $query) use ($ids, $model) {
                $query->whereRaw('id IN (
                    select distinct cam.crm_account_id from crm_account_managers cam
                    where cam.iam_user_id in (' . $ids . ')
                    and cam.iam_account_id = ' . (int) UserHelper::currentAccount()->id . '
                    and cam.deleted_at is null
                )');
                $this->orAssignedPipeline($query, $model);
            });

            return;
        }

        if (in_array($table, self::TEAM_OWNED_TABLES, true)) {
            $builder->where('iam_account_id', UserHelper::currentAccount()->id)
                ->where(function (Builder $query) use ($model) {
                    $query->whereIn('iam_user_id', $this->teamUserIds());
                    $this->orAssignedPipeline($query, $model);
                    $this->orProjectTask($query, $model);
                });

            return;
        }

        parent::apply($builder, $model);
    }

    /**
     * Update rules: the team's opportunities, quotes and tasks, otherwise the sales person rules.
     */
    public function checkUpdatePolicy(Model $model, Users $users): bool
    {
        $table = $model->getTable();

        // Pipeline assignment grants the same as for a sales person (leo4#1544).
        $isOpportunity = $table == 'crm_opportunities' || $table == 'crm_opportunities_perspective';

        if (($isOpportunity || in_array($table . ':update', $this->allowedOperations(), true))
            && PipelineAccessHelper::grants($model)) {
            return true;
        }

        if (in_array($table, self::TEAM_OWNED_TABLES, true)) {
            $accountId = UserHelper::currentAccount()->id;
            $team = $this->teamUserIds();

            // Team member's record, in the current account, both before and after the change so it can not be
            // moved to somebody outside the team or into another account.
            if (
                $model->getAttribute('iam_account_id') == $accountId
                && in_array((int) $model->getAttribute('iam_user_id'), $team, true)
                && in_array((int) $model->getOriginal('iam_user_id', $model->getAttribute('iam_user_id')), $team, true)
            ) {
                return true;
            }

            // Opportunities keep the "manager of the linked CRM account" rule of the sales person.
            if ($table == 'crm_opportunities' || $table == 'crm_opportunities_perspective') {
                return parent::checkUpdatePolicy($model, $users);
            }

            return false;
        }

        // Accounts: the lead may update the accounts managed by anybody in the team, not only its own.
        if ($table == 'crm_accounts' && in_array('crm_accounts:update', $this->allowedOperations())) {
            // Soft deleted manager rows do not count (same as apply()).
            return AccountManagers::withoutGlobalScopes()
                ->whereNull('deleted_at')
                ->whereIn('iam_user_id', $this->teamUserIds())
                ->where('iam_account_id', UserHelper::currentAccount()->id)
                ->where('crm_account_id', $model->id)
                ->exists();
        }

        return parent::checkUpdatePolicy($model, $users);
    }

    /**
     * Delete rules: deleting the opportunities, quotes and tasks of team members, otherwise the senior rules.
     */
    public function checkDeletePolicy(Model $model, Users $user): bool
    {
        $table = $model->getTable();

        if (in_array($table, ['crm_opportunities', 'crm_opportunities_perspective', 'crm_quotes', 'crm_tasks'], true)) {
            return $model->getAttribute('iam_account_id') == UserHelper::currentAccount()->id
                && in_array((int) $model->getAttribute('iam_user_id'), $this->teamUserIds(), true);
        }

        return parent::checkDeletePolicy($model, $user);
    }

    public function allowedOperations(): array
    {
        return array_values(array_unique(array_merge(parent::allowedOperations(), [
            // Team numbers (the sales person is kept away from other people's numbers; the lead gets the
            // account managers performance, scoped by the account like the manager)
            'crm_account_managers_performance:read',
            'crm_monthly_new_accounts_per_dist_performance:read',
        ])));
    }
}
