<?php

namespace NextDeveloper\CRM\Helpers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use NextDeveloper\Commons\Exceptions\NotAllowedException;
use NextDeveloper\IAM\Helpers\UserHelper;

/**
 * Role-name gates of the CRM actions and services (leo4#1536).
 *
 * system-admin may change any customer or opportunity, also when it is not on the customer's account team. Row
 * visibility already allows that: IAM orders a user's roles by level and system-admin (level 1, prefix '*') comes
 * before every CRM role, so its apply() (no filter) is used and UserHelper::can() lets it through. The explicit
 * "only a sales manager / sales admin may ..." checks did not know system-admin; they use the lists below.
 *
 * Only system-admin is added. sales-person is never in these lists: every registered user holds it.
 * An action that passes only because of system-admin is logged (see logOverride()).
 */
class CrmRoleGate
{
    public const SYSTEM_ADMIN = 'system-admin';

    /**
     * May run the sales-manager actions (enable/disable account or service, reassign an opportunity owner).
     */
    public const SALES_MANAGER_ROLES = ['sales-manager', 'sales-admin', self::SYSTEM_ADMIN];

    /**
     * May run the sales-admin actions (suspend / unsuspend an account).
     */
    public const SALES_ADMIN_ROLES = ['sales-admin', self::SYSTEM_ADMIN];

    /**
     * Role names used instead of the current user's roles; tests only (see fakeRoleNames()).
     *
     * @var string[]|null
     */
    private static ?array $fakeRoleNames = null;

    /**
     * Tests only: pretend the current user holds these roles (null restores the real lookup).
     *
     * @param string[]|null $roleNames
     */
    public static function fakeRoleNames(?array $roleNames): void
    {
        self::$fakeRoleNames = $roleNames;
    }

    /**
     * Role names of the current user in the account it acts in.
     *
     * @return string[]
     */
    public static function roleNames(): array
    {
        if (self::$fakeRoleNames !== null) {
            return self::$fakeRoleNames;
        }

        if (! UserHelper::me()) {
            return [];
        }

        $roles = UserHelper::getRoles();

        return $roles ? $roles->pluck('name')->filter()->values()->all() : [];
    }

    /**
     * @param string[] $allowed
     * @param string[]|null $roleNames the user's role names; null reads them for the current user
     */
    public static function holdsAny(array $allowed, ?array $roleNames = null): bool
    {
        $roleNames ??= self::roleNames();

        return count(array_intersect($allowed, $roleNames)) > 0;
    }

    /**
     * @param string[]|null $roleNames
     */
    public static function isSystemAdmin(?array $roleNames = null): bool
    {
        return self::holdsAny([self::SYSTEM_ADMIN], $roleNames);
    }

    /**
     * True when the user passes the gate only because it is system-admin (it holds none of the other allowed roles).
     *
     * @param string[] $allowed
     * @param string[]|null $roleNames
     */
    public static function isAdminOverride(array $allowed, ?array $roleNames = null): bool
    {
        $roleNames ??= self::roleNames();

        if (! self::isSystemAdmin($roleNames)) {
            return false;
        }

        return ! self::holdsAny(array_diff($allowed, [self::SYSTEM_ADMIN]), $roleNames);
    }

    /**
     * Throws when the current user holds none of $allowed. Logs the system-admin override.
     *
     * @param string[] $allowed
     *
     * @throws NotAllowedException
     */
    public static function authorize(array $allowed, string $message, string $action, ?Model $model = null): void
    {
        $roleNames = self::roleNames();

        if (! self::holdsAny($allowed, $roleNames)) {
            throw new NotAllowedException($message);
        }

        if (self::isAdminOverride($allowed, $roleNames)) {
            self::logOverride($action, $model);
        }
    }

    /**
     * Writes who changed what with the system-admin override, so changes on customers the admin is not on the
     * account team of can be traced.
     */
    public static function logOverride(string $action, ?Model $model = null): void
    {
        Log::info('[CRM] system-admin override', [
            'action'     => $action,
            'user'       => UserHelper::me()?->uuid,
            'account'    => UserHelper::currentAccount()?->uuid,
            'model'      => $model ? $model->getTable() : null,
            'model_uuid' => $model?->uuid ?? null,
        ]);
    }
}
