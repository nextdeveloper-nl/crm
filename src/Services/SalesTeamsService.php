<?php

namespace NextDeveloper\CRM\Services;

use NextDeveloper\Commons\Exceptions\NotAllowedException;
use NextDeveloper\CRM\Database\Models\SalesTeamMembers;
use NextDeveloper\CRM\Database\Models\SalesTeams;
use NextDeveloper\CRM\Services\AbstractServices\AbstractSalesTeamsService;
use NextDeveloper\IAM\Database\Models\AccountUsers;
use NextDeveloper\IAM\Database\Models\Users;
use NextDeveloper\IAM\Helpers\UserHelper;

/**
 * CRM sales teams (not the IAM team accounts). Used by SalesTeamLeadRole to find whose records a lead may work on.
 */
class SalesTeamsService extends AbstractSalesTeamsService
{
    // EDIT AFTER HERE - WARNING: ABOVE THIS LINE MAY BE REGENERATED AND YOU MAY LOSE CODE

    /**
     * Creates a team in the current account. The lead must be a user of this account and the alias must be free
     * (case insensitive) among the live teams of the account.
     *
     * @throws NotAllowedException
     */
    public static function create(array $data)
    {
        self::assertAliasFree($data['alias'] ?? null, UserHelper::currentAccount()->id);
        self::assertLeadInAccount($data['lead_iam_user_id'] ?? null, UserHelper::currentAccount()->id);

        return parent::create($data);
    }

    /**
     * Updates a team. Same checks as create(); the alias check skips the team itself.
     *
     * @throws NotAllowedException
     */
    public static function update($id, array $data)
    {
        $team = SalesTeams::where('uuid', $id)->first();

        if ($team) {
            self::assertAliasFree($data['alias'] ?? null, $team->iam_account_id, $team->id);
            self::assertLeadInAccount($data['lead_iam_user_id'] ?? null, $team->iam_account_id);
        }

        return parent::update($id, $data);
    }

    /**
     * Deletes a team together with its memberships, so no member is left pointing at a deleted team.
     */
    public static function delete($id)
    {
        $team = SalesTeams::where('uuid', $id)->first();

        if ($team) {
            SalesTeamMembers::withoutGlobalScopes()
                ->where('crm_sales_team_id', $team->id)
                ->whereNull('deleted_at')
                ->get()
                ->each(fn (SalesTeamMembers $member) => $member->delete());
        }

        return parent::delete($id);
    }

    /**
     * Ids of the iam users working in one team, lead included, in a stable order (ascending id) so a
     * round-robin over the list is repeatable. Soft deleted teams/memberships give nobody; only users
     * that are still members of the team's account are returned.
     * Read without global scopes: the caller (flow item assignment) may run for a user who can not see the team.
     *
     * @return int[]
     */
    public static function getOrderedMemberIds(int $teamId): array
    {
        $team = SalesTeams::withoutGlobalScopes()->whereNull('deleted_at')->where('id', $teamId)->first();

        if (!$team) {
            return [];
        }

        $ids = SalesTeamMembers::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where('iam_account_id', $team->iam_account_id)
            ->where('crm_sales_team_id', $team->id)
            ->pluck('member_iam_user_id')
            ->all();

        if ($team->lead_iam_user_id) {
            $ids[] = $team->lead_iam_user_id;
        }

        // Drop people who left the account since they joined the team.
        $inAccount = AccountUsers::withoutGlobalScopes()
            ->where('iam_account_id', $team->iam_account_id)
            ->whereIn('iam_user_id', $ids)
            ->pluck('iam_user_id')
            ->all();

        $ids = array_values(array_unique(array_map('intval', array_intersect($ids, $inAccount))));
        sort($ids);

        return $ids;
    }

    private static function assertAliasFree(?string $alias, int $accountId, ?int $exceptTeamId = null): void
    {
        if ($alias === null || $alias === '') {
            return;
        }

        $query = SalesTeams::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where('iam_account_id', $accountId)
            ->whereRaw('lower(alias) = ?', [mb_strtolower($alias)]);

        if ($exceptTeamId !== null) {
            $query->where('id', '!=', $exceptTeamId);
        }

        if ($query->exists()) {
            throw new NotAllowedException('A sales team with this alias already exists in your account.');
        }
    }

    private static function assertLeadInAccount(?string $leadUuid, int $accountId): void
    {
        if ($leadUuid === null || $leadUuid === '') {
            return;
        }

        $lead = Users::withoutGlobalScopes()->where('uuid', $leadUuid)->first();

        $isMember = $lead && AccountUsers::withoutGlobalScopes()
            ->where('iam_user_id', $lead->id)
            ->where('iam_account_id', $accountId)
            ->exists();

        if (! $isMember) {
            throw new NotAllowedException('The team lead must be a user of your account.');
        }
    }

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
