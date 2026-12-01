<?php

namespace NextDeveloper\CRM\Services;

use NextDeveloper\Commons\Exceptions\NotAllowedException;
use NextDeveloper\CRM\Database\Models\SalesTeamMembers;
use NextDeveloper\CRM\Database\Models\SalesTeams;
use NextDeveloper\CRM\Services\AbstractServices\AbstractSalesTeamMembersService;
use NextDeveloper\IAM\Database\Models\AccountUsers;
use NextDeveloper\IAM\Database\Models\Users;
use NextDeveloper\IAM\Helpers\UserHelper;

/**
 * Members of the CRM sales teams (see SalesTeamsService).
 */
class SalesTeamMembersService extends AbstractSalesTeamMembersService
{
    // EDIT AFTER HERE - WARNING: ABOVE THIS LINE MAY BE REGENERATED AND YOU MAY LOSE CODE

    /**
     * Adds a user to a team of the current account. The team must be one the caller can see (its scope already
     * limits it to the account), the user must belong to the account and may sit in one live team only.
     *
     * @throws NotAllowedException
     */
    public static function create(array $data)
    {
        $team = SalesTeams::where('uuid', $data['crm_sales_team_id'] ?? null)->first();

        if (! $team) {
            throw new NotAllowedException('We cannot find the sales team. Maybe you do not have permission to use it?');
        }

        self::assertMemberAllowed($data['member_iam_user_id'] ?? null, $team->iam_account_id);

        return parent::create($data);
    }

    /**
     * Updating a membership (moving it to another team) follows the same rules as adding it.
     *
     * @throws NotAllowedException
     */
    public static function update($id, array $data)
    {
        $membership = SalesTeamMembers::where('uuid', $id)->first();

        if ($membership) {
            if (array_key_exists('crm_sales_team_id', $data)) {
                $team = SalesTeams::where('uuid', $data['crm_sales_team_id'])->first();

                if (! $team || $team->iam_account_id != $membership->iam_account_id) {
                    throw new NotAllowedException('We cannot find the sales team. Maybe you do not have permission to use it?');
                }
            }

            if (array_key_exists('member_iam_user_id', $data)) {
                self::assertMemberAllowed($data['member_iam_user_id'], $membership->iam_account_id, $membership->id);
            }
        }

        return parent::update($id, $data);
    }

    private static function assertMemberAllowed(?string $memberUuid, int $accountId, ?int $exceptMembershipId = null): void
    {
        $user = Users::withoutGlobalScopes()->where('uuid', $memberUuid)->first();

        $isMember = $user && AccountUsers::withoutGlobalScopes()
            ->where('iam_user_id', $user->id)
            ->where('iam_account_id', $accountId)
            ->exists();

        if (! $isMember) {
            throw new NotAllowedException('The member must be a user of your account.');
        }

        // One live team per user per account (the database enforces it too, this gives a readable error).
        $query = SalesTeamMembers::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where('iam_account_id', $accountId)
            ->where('member_iam_user_id', $user->id);

        if ($exceptMembershipId !== null) {
            $query->where('id', '!=', $exceptMembershipId);
        }

        if ($query->exists()) {
            throw new NotAllowedException('This user is already in a sales team.');
        }
    }
}
