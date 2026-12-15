<?php

namespace NextDeveloper\CRM\Actions\Concerns;

use NextDeveloper\Commons\Exceptions\NotAllowedException;
use NextDeveloper\CRM\Helpers\CrmRoleGate;

/**
 * Account administration actions (suspend, unsuspend, enable/disable account or service) change the state of a
 * customer's account, so only a sales manager (or a sales admin, as for Opportunities\ChangeOwner) may run them.
 * system-admin passes both checks too, also on customers it is not on the account team of (leo4#1536); such a run
 * is logged by CrmRoleGate.
 * Before this the panel was the only thing hiding these actions from a sales person; the API accepted them.
 *
 * Call requireSalesManager() at the top of the action constructor, before parent::__construct(), so a refused
 * request does not leave an action record behind.
 */
trait RequiresSalesManager
{
    /**
     * @throws NotAllowedException when the current user is neither sales-manager, sales-admin nor system-admin.
     */
    protected function requireSalesManager(): void
    {
        CrmRoleGate::authorize(CrmRoleGate::SALES_MANAGER_ROLES, 'Only a sales manager can run this action.', static::class);
    }

    /**
     * Suspending and unsuspending an account is a sales-admin decision: sales managers and sales persons can not
     * run it (they can hide or deactivate the customer for themselves instead).
     *
     * @throws NotAllowedException when the current user is neither sales-admin nor system-admin.
     */
    protected function requireSalesAdmin(): void
    {
        CrmRoleGate::authorize(CrmRoleGate::SALES_ADMIN_ROLES, 'Only a sales admin can suspend or unsuspend accounts.', static::class);
    }
}
