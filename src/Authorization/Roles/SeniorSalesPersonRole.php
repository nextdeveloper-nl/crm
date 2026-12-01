<?php

namespace NextDeveloper\CRM\Authorization\Roles;

use Illuminate\Database\Eloquent\Model;
use NextDeveloper\Commons\Helpers\DatabaseHelper;
use NextDeveloper\IAM\Database\Models\Users;
use NextDeveloper\IAM\Helpers\UserHelper;

/**
 * Senior sales person: the step between sales-person (150) and sales-team-lead (135).
 *
 * Same row scope as a sales person (own records only), but trusted with the clean up and import work that a plain
 * sales person is kept away from: it may delete its own quotes and the projects of its account, run importers and
 * read the importer runs and the daily new accounts numbers. It still can not see other people's records.
 *
 * Row scoping (apply) and the update policy are inherited from SalesPersonRole.
 */
class SeniorSalesPersonRole extends SalesPersonRole
{
    public const NAME = 'senior-sales-person';

    public const LEVEL = 140;

    public const DESCRIPTION = 'Senior Sales Person: sales person who can also delete own quotes and projects and run importers.';

    // The parent reads its own constants through self::, so the identity getters are overridden here.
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
     * Delete rules on top of the sales person ones: own quotes and the projects of the current account.
     */
    public function checkDeletePolicy(Model $model, Users $user): bool
    {
        $table = $model->getTable();

        if ($table == 'crm_quotes') {
            // Same ownership rule as the rest of the sales person records: current account and the user itself.
            return in_array('crm_quotes:delete', $this->allowedOperations())
                && $model->getAttribute('iam_account_id') == UserHelper::currentAccount()->id
                && $model->getAttribute('iam_user_id') == UserHelper::me()->id;
        }

        if ($table == 'crm_projects') {
            // Projects are shared by the account (see SalesPersonRole::apply and checkUpdatePolicy).
            return in_array('crm_projects:delete', $this->allowedOperations())
                && $model->getAttribute('iam_account_id') == UserHelper::currentAccount()->id;
        }

        return parent::checkDeletePolicy($model, $user);
    }

    public function allowedOperations(): array
    {
        return array_values(array_unique(array_merge(parent::allowedOperations(), [
            // Clean up: own quotes (checkDeletePolicy) and the projects of the account
            'crm_quotes:delete',
            'crm_projects:delete',
            // Importers (lead sources): a sales person may only read them
            'crm_importers:create',
            'crm_importers:update',
            'crm_importer_runs:read',
            // Own account managers rows (drop an account from the own list)
            'crm_account_managers:delete',
            'crm_user_managers:delete',
            // Numbers
            'crm_daily_new_accounts_performance:read',
        ])));
    }
}
