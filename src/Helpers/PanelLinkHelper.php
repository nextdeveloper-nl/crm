<?php

namespace NextDeveloper\CRM\Helpers;

use NextDeveloper\CRM\Database\Models\Opportunities;
use NextDeveloper\IAM\Database\Models\Accounts;

/**
 * Links to CRM records in the panel, for emails and notifications.
 *
 * A record is only visible in the account that owns it, while the reader may be signed in to another of their
 * accounts. So every link carries the owning account as `?account={uuid}`: the panel uses it to offer
 * "switch to that account and open" instead of a page that cannot load the record.
 */
class PanelLinkHelper
{
    public static function opportunity(Opportunities $opportunity): string
    {
        return self::build(
            (string) config('leo.support.panel_url', 'https://cloud.plusclouds.com'),
            'crm/opportunity/'.$opportunity->uuid,
            self::accountUuid($opportunity->iam_account_id)
        );
    }

    public static function build(string $panelUrl, string $path, ?string $accountUuid = null): string
    {
        $url = rtrim($panelUrl, '/').'/'.ltrim($path, '/');

        if ($accountUuid) {
            $url .= (str_contains($url, '?') ? '&' : '?').'account='.rawurlencode($accountUuid);
        }

        return $url;
    }

    private static function accountUuid(?int $accountId): ?string
    {
        if (! $accountId) {
            return null;
        }

        return Accounts::withoutGlobalScopes()->where('id', $accountId)->value('uuid');
    }
}
