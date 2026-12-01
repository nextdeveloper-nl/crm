<?php

namespace NextDeveloper\CRM\Services;

use NextDeveloper\CRM\Database\Models\SalesTeamMembers;
use NextDeveloper\CRM\Database\Models\SalesTeams;

/**
 * CRM sales teams (not the IAM team accounts). Used by SalesTeamLeadRole to find whose records a lead may work on.
 */
class SalesTeamsService
{
    /**
     * Ids of the iam users in the teams the given user leads in the given account, always including the lead.
     * A user who leads no team gets only their own id (so a team lead without a team behaves like a senior).
     *
     * @return int[]
     */
    public static function getTeamMemberIds(int $leadUserId, int $iamAccountId): array
    {
        // Teams are read without global scopes: this runs inside the authorization scope of the role itself,
        // going through it again would recurse. withoutGlobalScopes() also drops the soft delete scope, so deleted
        // rows are excluded by hand: a deleted team or membership must never grant access. No memo on purpose: a
        // static one would outlive a request in queue workers and keep serving removed members.
        $teamIds = SalesTeams::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where('iam_account_id', $iamAccountId)
            ->where('lead_iam_user_id', $leadUserId)
            ->pluck('id')
            ->all();

        $memberIds = [];

        if (count($teamIds) > 0) {
            $memberIds = SalesTeamMembers::withoutGlobalScopes()
                ->whereNull('deleted_at')
                ->where('iam_account_id', $iamAccountId)
                ->whereIn('crm_sales_team_id', $teamIds)
                ->pluck('member_iam_user_id')
                ->all();
        }

        $memberIds[] = $leadUserId;

        return array_values(array_unique(array_map('intval', $memberIds)));
    }

    /**
     * Whether both users sit in the same team led by the given lead (used to limit opportunity reassign).
     */
    public static function isInTeamOf(int $leadUserId, int $iamAccountId, int $userId): bool
    {
        return in_array($userId, self::getTeamMemberIds($leadUserId, $iamAccountId), true);
    }
}
