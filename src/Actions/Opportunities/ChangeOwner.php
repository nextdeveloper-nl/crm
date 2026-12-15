<?php

namespace NextDeveloper\CRM\Actions\Opportunities;

use NextDeveloper\Commons\Actions\AbstractAction;
use NextDeveloper\Commons\Common\Cache\CacheHelper;
use NextDeveloper\Commons\Exceptions\NotAllowedException;
use NextDeveloper\CRM\Database\Models\Opportunities;
use NextDeveloper\CRM\Helpers\CrmRoleGate;
use NextDeveloper\CRM\Services\SalesTeamsService;
use NextDeveloper\Events\Services\Events;
use NextDeveloper\Flow\Database\Models\Items;
use NextDeveloper\Flow\Services\ItemsService;
use NextDeveloper\IAM\Database\Scopes\AuthorizationScope;
use NextDeveloper\IAM\Helpers\UserHelper;

/**
 * Changes the owner (iam_user_id) of a CRM opportunity.
 * Only sales-managers, sales-admins and system-admins are allowed to reassign ownership (sales-team-leads inside
 * their own team).
 */
class ChangeOwner extends AbstractAction
{
    public const EVENTS = [
        'owner-changed:NextDeveloper\CRM\Opportunities',
    ];

    public const PARAMS = [
        'iam_user_id' => 'string|required',
    ];

    /**
     * @throws NotAllowedException
     */
    public function __construct(Opportunities $opportunity, $params = null)
    {
        $this->model = $opportunity;

        parent::__construct($params);
    }

    /**
     * @throws NotAllowedException
     */
    public function handle(): void
    {
        $this->setProgress(0, 'Starting ownership change');

        // A sales-team-lead is also allowed, but only inside its own team (checked after the new owner is resolved).
        // system-admin is allowed like a sales manager, also when it is not on the account team (leo4#1536).
        $roleNames = CrmRoleGate::roleNames();
        $isManager = CrmRoleGate::holdsAny(CrmRoleGate::SALES_MANAGER_ROLES, $roleNames);
        $isTeamLeadOnly = !$isManager && CrmRoleGate::holdsAny(['sales-team-lead'], $roleNames);

        if (!$isManager && !$isTeamLeadOnly) {
            $this->setFinishedWithError('Only sales-managers, sales-team-leads and sales-admins can change the owner of an opportunity.');
            return;
        }

        if (CrmRoleGate::isAdminOverride(CrmRoleGate::SALES_MANAGER_ROLES, $roleNames)) {
            CrmRoleGate::logOverride(static::class, $this->model);
        }

        // Multi-tenancy: the action receives a model, it does not look it up, so ownership is checked here. Only the
        // account that owns the opportunity may reassign it (trusted server code excepted).
        if (!UserHelper::bypassRolesCheck()
            && (int) $this->model->iam_account_id !== (int) UserHelper::currentAccount()->id) {
            $this->setFinishedWithError('The opportunity does not belong to your account.');
            return;
        }

        $newOwner = UserHelper::getWithId($this->params['iam_user_id']);

        if (!$newOwner) {
            $this->setFinishedWithError('The specified user could not be found.');
            return;
        }

        // The new owner must be a member of the account that owns the opportunity: handing a deal (and the notes,
        // quotes and contacts behind it) to a user of another company would give that company the trade secrets.
        $isMember = \NextDeveloper\IAM\Database\Models\AccountUsers::withoutGlobalScopes()
            ->where('iam_user_id', $newOwner->id)
            ->where('iam_account_id', $this->model->iam_account_id)
            ->exists();

        if (!$isMember) {
            $this->setFinishedWithError('The new owner must be a member of the opportunity\'s account.');
            return;
        }

        // A team lead may only move an opportunity between members of its own team: both the current owner and the
        // new owner must be in the team the lead leads (the manager keeps the cross team reassign).
        if ($isTeamLeadOnly) {
            $leadId = (int) UserHelper::me()->id;
            $accountId = (int) $this->model->iam_account_id;

            if (
                !SalesTeamsService::isInTeamOf($leadId, $accountId, (int) $this->model->iam_user_id) ||
                !SalesTeamsService::isInTeamOf($leadId, $accountId, (int) $newOwner->id)
            ) {
                $this->setFinishedWithError('A sales team lead can only reassign opportunities between the members of its own team.');
                return;
            }
        }

        $this->setProgress(50, 'Assigning new owner');

        // Run as admin because the current user may not have permission to write iam_user_id directly.
        UserHelper::runAsAdmin(function () use ($newOwner) {
            $this->model->update([
                'iam_user_id' => $newOwner->id,
            ]);
        });

        // Clear all cached representations of this opportunity so stale data is not served.
        CacheHelper::deleteKeys(Opportunities::class, $this->model->uuid);

        $this->setProgress(75, 'Updating related flow items');

        UserHelper::runAsAdmin(function () use ($newOwner) {
            Items::withoutGlobalScope(AuthorizationScope::class)
                ->where('object_type', 'NextDeveloper\CRM\Opportunities')
                ->where('object_id', $this->model->id)
                ->each(function (Items $item) use ($newOwner) {
                    ItemsService::update($item->uuid, [
                        'iam_user_id' => $newOwner->uuid,
                    ]);
                });
        });

        $this->setProgress(90, 'Firing event');
        Events::fire('owner-changed:NextDeveloper\CRM\Opportunities', $this->model->fresh());

        $this->setFinished('Opportunity owner changed to ' . $newOwner->fullname);
    }
}
