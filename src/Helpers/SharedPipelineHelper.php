<?php

namespace NextDeveloper\CRM\Helpers;

use NextDeveloper\CRM\Database\Models\Accounts;
use NextDeveloper\CRM\Database\Models\Opportunities;
use NextDeveloper\IAM\Database\Scopes\AuthorizationScope;
use NextDeveloper\IAM\Helpers\UserHelper;

/**
 * Shared pipelines (leo4#1543): the flow board lists every card on the pipelines of the account, so the whole team of
 * that account sees each other's deals there. A sales person may therefore read a colleague's opportunity that sits
 * on a pipeline of the current account, read the notes of its customer and add a note to it. The opportunity itself
 * stays read-only for them (update/delete policies are unchanged) and the customer list (crm_accounts) is not widened.
 */
class SharedPipelineHelper
{
    /** The object_type flow_items stores for a card linked to a CRM opportunity. */
    public const OPPORTUNITY_OBJECT_TYPE = 'NextDeveloper\CRM\Opportunities';

    /**
     * SQL condition "id is an opportunity on a pipeline of the account", for a query on crm_opportunities or its
     * perspective. Bindings: [object_type, account id].
     *
     * @return array{0: string, 1: array<int, int|string>}
     */
    public static function opportunityOnPipelineCondition(int $accountId): array
    {
        return [
            'id in (
                select fi.object_id from flow_items fi
                where fi.object_type = ? and fi.iam_account_id = ? and fi.deleted_at is null
            )',
            [self::OPPORTUNITY_OBJECT_TYPE, $accountId],
        ];
    }

    /**
     * SQL condition "crm_account_id is a customer the user may read the notes of": the CRM accounts the user manages
     * in the account, and the customers of the account's opportunities that sit on one of its pipelines.
     * Wrapped in parentheses: it is an OR and whereRaw() does not group it. Bindings: [user id, account id, account id,
     * object_type, account id].
     *
     * @return array{0: string, 1: array<int, int|string>}
     */
    public static function notesCustomerCondition(int $userId, int $accountId): array
    {
        return [
            '(crm_account_id in (
                select cam.crm_account_id from crm_account_managers cam
                where cam.iam_user_id = ? and cam.iam_account_id = ? and cam.deleted_at is null
            ) or crm_account_id in (
                select o.crm_account_id from crm_opportunities o
                where o.iam_account_id = ? and o.deleted_at is null and o.id in (
                    select fi.object_id from flow_items fi
                    where fi.object_type = ? and fi.iam_account_id = ? and fi.deleted_at is null
                )
            ))',
            [$userId, $accountId, $accountId, self::OPPORTUNITY_OBJECT_TYPE, $accountId],
        ];
    }

    /**
     * The id of the CRM account with the given uuid (or id) when it is the customer of an opportunity of the current
     * account that sits on one of its pipelines; null otherwise. Used to let a team member add a note to a colleague's
     * customer from a pipeline card, although the customer is not in their own customer list.
     */
    public static function sharedCustomerId(int|string|null $crmAccountIdOrUuid): ?int
    {
        $account = UserHelper::currentAccount();

        if ($crmAccountIdOrUuid === null || $crmAccountIdOrUuid === '' || ! $account) {
            return null;
        }

        $query = Accounts::withoutGlobalScope(AuthorizationScope::class);
        is_numeric($crmAccountIdOrUuid)
            ? $query->where('id', (int) $crmAccountIdOrUuid)
            : $query->where('uuid', $crmAccountIdOrUuid);

        $crmAccount = $query->first();

        if (! $crmAccount) {
            return null;
        }

        $accountId = (int) $account->id;

        $isShared = Opportunities::withoutGlobalScope(AuthorizationScope::class)
            ->where('crm_account_id', $crmAccount->id)
            ->where('iam_account_id', $accountId)
            ->whereRaw(...self::opportunityOnPipelineCondition($accountId))
            ->exists();

        return $isShared ? (int) $crmAccount->id : null;
    }
}
