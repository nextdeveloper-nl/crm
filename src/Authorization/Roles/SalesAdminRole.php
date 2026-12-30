<?php

namespace NextDeveloper\CRM\Authorization\Roles;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use NextDeveloper\CRM\Database\Models\AccountManagers;
use NextDeveloper\CRM\Helpers\CampaignPerspectiveHelper;
use NextDeveloper\IAM\Authorization\Roles\AbstractRole;
use NextDeveloper\IAM\Authorization\Roles\IAuthorizationRole;
use NextDeveloper\IAM\Database\Models\Users;
use NextDeveloper\IAM\Helpers\UserHelper;

class SalesAdminRole extends AbstractRole implements IAuthorizationRole
{
    public const NAME = 'sales-admin';

    public const LEVEL = 100;

    public const DESCRIPTION = 'Sales Admin who has full access to CRM module.';

    public const DB_PREFIX = 'crm';

    /**
     * Applies basic member role sql for Eloquent
     *
     * @param Builder $builder
     * @param Model $model
     * @return void
     */
    public function apply(Builder $builder, Model $model)
    {
        //  Opportunities, projects and tasks are always bound to the account they were created in,
        //  otherwise they leak into every other account the user is a member of.
        if(
            $model->getTable() == 'crm_opportunities' ||
            $model->getTable() == 'crm_opportunities_perspective' ||
            $model->getTable() == 'crm_projects' ||
            $model->getTable() == 'crm_tasks'
        ) {
            $builder->where('iam_account_id', UserHelper::currentAccount()->id);
            return;
        }

        // Customer Lists / Customers tabs of a campaign: the rows of every campaign of the current account
        // (leo4#1391). Without this the target users view, which has no owner column, is not filtered at all.
        if(CampaignPerspectiveHelper::isCampaignPerspective($model)) {
            CampaignPerspectiveHelper::apply($builder, $model, false);
            return;
        }

        // This role can see all
    }

    public function checkPrivileges(?Users $users = null)
    {
        //return UserHelper::hasRole(self::NAME, $users);
    }

    public function checkUpdatePolicy(Model $model, Users $user): bool
    {
        return true;
    }

    public function checkDeletePolicy(Model $model, Users $user): bool
    {
        return true;
    }

    public function getModule()
    {
        return 'crm';
    }

    public function allowedOperations() :array
    {
        return [
            'crm_accounts:read',
            'crm_accounts:create',
            'crm_accounts:update',
            'crm_users:read',
            'crm_users:create',
            'crm_users:update',
            'crm_account_managers:read',
            'crm_account_managers:create',
            'crm_account_managers:delete',
            'crm_account_perspectives:read',
            'crm_account_users_perspective:read',
            'crm_ideal_customer_profiles:read',
            // Shared lookup lists (no owner or account column, same rows for everyone): picked from on ideal customer
            // profiles and company profiles, and read by the AI assistant. Read only (leo4#1603).
            'crm_sector_focus:read',
            'crm_regulatory_compliance:read',
            'crm_technologies:read',
            'crm_ideal_customer_profiles:create',
            'crm_ideal_customer_profiles:update',
            'crm_ideal_customer_profiles:delete',
            'crm_opportunities:read',
            'crm_opportunities:create',
            'crm_opportunities:update',
            'crm_opportunities:delete',
            'crm_user_managers:read',
            'crm_user_managers:create',
            'crm_user_managers:delete',
            'crm_users_perspective:read',
            'crm_quotes:read',
            'crm_quotes:create',
            'crm_quotes:update',
            'crm_quotes:delete',
            'crm_quote_items:read',
            'crm_quote_items:create',
            'crm_quote_items:update',
            'crm_quote_items:delete',
            'crm_opportunities:read',
            'crm_opportunities:create',
            'crm_opportunities:update',
            'crm_opportunities:delete',
            'crm_offerings:read',
            'crm_offerings:create',
            'crm_offerings:update',
            'crm_offerings:delete',
            'crm_industries:read',
            'crm_industries:create',
            'crm_industries:update',
            'crm_industries:delete',
            'crm_calls:read',
            'crm_calls:create',
            'crm_calls:update',
            'crm_calls:delete',
            'crm_tasks:read',
            'crm_tasks:create',
            'crm_tasks:update',
            'crm_tasks:delete',
            'crm_notes:read',
            'crm_notes:create',
            'crm_notes:update',
            'crm_notes:delete',
            // Contacts of a CRM account (Agenda contacts linked to accounts) and who they are shared with
            'crm_account_contacts:read',
            'crm_account_contacts:create',
            'crm_account_contacts:update',
            'crm_account_contacts:delete',
            'crm_account_contact_shares:read',
            'crm_account_contact_shares:create',
            'crm_account_contact_shares:delete',
            // Lead importer: managers/admins manage connections, runs are read-only audit
            'crm_importers:read',
            'crm_importers:create',
            'crm_importers:update',
            'crm_importers:delete',
            'crm_importer_runs:read',
            'crm_meetings:read',
            'crm_meetings:create',
            'crm_meetings:update',
            'crm_meetings:delete',
            'crm_campaigns:read',
            // Mailing analytics (stats, per-email, replies) - see CampaignAnalyticsService
            'crm_campaign_analytics:read',
            'crm_campaigns:create',
            'crm_campaigns:update',
            'crm_campaigns:delete',
            'crm_targets:read',
            'crm_targets:create',
            'crm_targets:update',
            'crm_targets:delete',
            'crm_target_users:read',
            'crm_target_users:create',
            'crm_target_users:update',
            'crm_target_users:delete',
            'crm_campaign_targets:read',
            'crm_campaign_targets:create',
            'crm_campaign_targets:update',
            'crm_campaign_targets:delete',
            // Customer Lists / Customers tabs of a campaign, scoped in apply() (leo4#1391)
            'crm_campaign_targets_perspective:read',
            'crm_campaign_target_users_perspective:read',
            'crm_email_templates:read',
            'crm_email_templates:create',
            'crm_email_templates:update',
            'crm_email_templates:delete',

            'crm_sales_people_perspective:read',
            'crm_opportunities_performance:read',
            'crm_leo_active_customers_perspective:read',
            'crm_stats_performances_perspective:read',
            'crm_daily_new_accounts_performance:read',
            'crm_weekly_new_accounts_performance:read',
            'crm_monthly_new_accounts_performance:read',
            'crm_monthly_new_accounts_per_dist_performance:read',
            'crm_monthly_paying_customers_performance:read',
            'crm_account_managers_performance:read',
            // Projects (external repos / boards). The token is write-only; see Projects model.
            'crm_projects:read',
            'crm_projects:create',
            'crm_projects:update',
            'crm_projects:delete',
        ];
    }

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

    public function canBeApplied($column)
    {
        if(self::DB_PREFIX === '*') {
            return true;
        }

        if(Str::startsWith($column, self::DB_PREFIX)) {
            return true;
        }

        return false;
    }

    public function getDbPrefix()
    {
        return self::DB_PREFIX;
    }

    public function checkRules(Users $users): bool
    {
        // TODO: Implement checkRules() method.
    }
}
