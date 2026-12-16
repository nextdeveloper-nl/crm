<?php

namespace NextDeveloper\CRM\Helpers;

use Illuminate\Database\Eloquent\Model;
use NextDeveloper\Commons\Helpers\DatabaseHelper;
use NextDeveloper\IAM\Helpers\UserHelper;

/**
 * Pipeline assignment grants CRM access (leo4#1544, leo4#1543).
 *
 * A sales person is assigned to a flow pipeline of the current account when they are its responsible person
 * (flow_pipelines.responsible_iam_user_id) or a member or the lead of the CRM sales team set on it
 * (flow_pipelines.crm_sales_team_id). They may then see and work on every deal on that pipeline, the customers
 * of those deals, and the customers' notes, quotes, tasks, calls and meetings. Nothing is stored: the grant is
 * computed live, so removing someone as responsible (or from the team) removes the access at once.
 *
 * Every condition is returned as [sql, bindings] for whereRaw() and is wrapped in parentheses.
 */
class PipelineAccessHelper
{
    /** The object_type flow_items stores for a card linked to a CRM opportunity. */
    public const OPPORTUNITY_OBJECT_TYPE = 'NextDeveloper\CRM\Opportunities';

    /**
     * The tables the grant covers, and how each row links to the assigned deals:
     * 'self' = the row is the deal, 'customer' = the row is the customer, otherwise the linking columns.
     */
    private const TABLE_LINKS = [
        'crm_opportunities' => ['self'],
        'crm_opportunities_perspective' => ['self'],
        'crm_accounts' => ['customer'],
        'crm_accounts_perspective' => ['customer'],
        'crm_notes' => ['crm_account_id'],
        'crm_tasks' => ['crm_account_id'],
        'crm_quotes' => ['crm_opportunity_id'],
        'crm_quotes_perspective' => ['crm_opportunity_id'],
        'crm_calls' => ['crm_opportunity_id', 'crm_account_id'],
        'crm_meetings' => ['crm_opportunity_id', 'crm_account_id'],
    ];

    public static function covers(string $table): bool
    {
        return array_key_exists($table, self::TABLE_LINKS);
    }

    /**
     * Pipelines of the account the user is assigned to.
     *
     * @return array{0: string, 1: array<int, int|string>}
     */
    public static function assignedPipelines(int $userId, int $accountId): array
    {
        // The team link comes with flow's 2026_12_02_flow_pipelines_sales_team.sql; until that DDL is applied only
        // the responsible person is assigned (referencing the missing column would break every scoped query).
        if (! DatabaseHelper::isColumnExists('flow_pipelines', 'crm_sales_team_id')) {
            return [
                '(select fp.id from flow_pipelines fp
                    where fp.iam_account_id = ? and fp.deleted_at is null and fp.responsible_iam_user_id = ?)',
                [$accountId, $userId],
            ];
        }

        return [
            '(select fp.id from flow_pipelines fp
                where fp.iam_account_id = ? and fp.deleted_at is null and (
                    fp.responsible_iam_user_id = ?
                    or fp.crm_sales_team_id in (
                        select st.id from crm_sales_teams st
                        where st.iam_account_id = ? and st.deleted_at is null and (
                            st.lead_iam_user_id = ?
                            or st.id in (
                                select stm.crm_sales_team_id from crm_sales_team_members stm
                                where stm.member_iam_user_id = ? and stm.deleted_at is null
                            )
                        )
                    )
                ))',
            [$accountId, $userId, $accountId, $userId, $userId],
        ];
    }

    /**
     * Ids of the opportunities on the assigned pipelines (the deals of the account only).
     *
     * @return array{0: string, 1: array<int, int|string>}
     */
    public static function assignedOpportunities(int $userId, int $accountId): array
    {
        [$pipelines, $bindings] = self::assignedPipelines($userId, $accountId);

        return [
            '(select o.id from crm_opportunities o
                where o.iam_account_id = ? and o.deleted_at is null and o.id in (
                    select fi.object_id from flow_items fi
                    where fi.object_type = ? and fi.deleted_at is null and fi.flow_pipeline_id in '.$pipelines.'
                ))',
            array_merge([$accountId, self::OPPORTUNITY_OBJECT_TYPE], $bindings),
        ];
    }

    /**
     * Ids of the customers (crm_accounts) of the opportunities on the assigned pipelines.
     *
     * @return array{0: string, 1: array<int, int|string>}
     */
    public static function assignedCustomers(int $userId, int $accountId): array
    {
        [$pipelines, $bindings] = self::assignedPipelines($userId, $accountId);

        return [
            '(select o.crm_account_id from crm_opportunities o
                where o.iam_account_id = ? and o.deleted_at is null and o.crm_account_id is not null and o.id in (
                    select fi.object_id from flow_items fi
                    where fi.object_type = ? and fi.deleted_at is null and fi.flow_pipeline_id in '.$pipelines.'
                ))',
            array_merge([$accountId, self::OPPORTUNITY_OBJECT_TYPE], $bindings),
        ];
    }

    /**
     * Condition "the row of $table belongs to a deal on a pipeline the user is assigned to", or null when the
     * table is not covered.
     *
     * @return array{0: string, 1: array<int, int|string>}|null
     */
    public static function condition(string $table, int $userId, int $accountId): ?array
    {
        if (! self::covers($table)) {
            return null;
        }

        $parts = [];
        $bindings = [];

        foreach (self::TABLE_LINKS[$table] as $link) {
            [$sql, $linkBindings] = match ($link) {
                'self' => self::assignedOpportunities($userId, $accountId),
                'customer', 'crm_account_id' => self::assignedCustomers($userId, $accountId),
                'crm_opportunity_id' => self::assignedOpportunities($userId, $accountId),
            };

            $column = in_array($link, ['self', 'customer'], true) ? 'id' : $link;
            $parts[] = $column.' in '.$sql;
            $bindings = array_merge($bindings, $linkBindings);
        }

        return ['('.implode(' or ', $parts).')', $bindings];
    }

    /**
     * Condition for the current user and account; null when the table is not covered or nobody acts.
     *
     * @return array{0: string, 1: array<int, int|string>}|null
     */
    public static function conditionForMe(string $table): ?array
    {
        $user = UserHelper::me();
        $account = UserHelper::currentAccount();

        if (! $user || ! $account) {
            return null;
        }

        return self::condition($table, (int) $user->id, (int) $account->id);
    }

    /**
     * Whether the stored row (its state before any pending change) is granted to the current user through a
     * pipeline assignment. A record moved onto a deal or customer the user cannot see is refused separately by
     * TenantHelper::guardWrite.
     */
    public static function grants(Model $model): bool
    {
        $condition = self::conditionForMe($model->getTable());

        if ($condition === null || ! $model->getKey()) {
            return false;
        }

        $account = UserHelper::currentAccount();

        // Records written in another account are never granted, also when they point at a granted customer.
        if (! in_array($model->getTable(), ['crm_accounts', 'crm_accounts_perspective'], true)) {
            $before = (int) $model->getOriginal('iam_account_id', $model->getAttribute('iam_account_id'));
            $after = (int) $model->getAttribute('iam_account_id');

            if ($before !== (int) $account->id || $after !== (int) $account->id) {
                return false;
            }
        }

        return $model->newQueryWithoutScopes()
            ->where($model->getKeyName(), $model->getKey())
            ->whereRaw(...$condition)
            ->exists();
    }
}
