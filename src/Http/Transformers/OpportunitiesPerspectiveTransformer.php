<?php

namespace NextDeveloper\CRM\Http\Transformers;

use Illuminate\Support\Facades\Cache;
use NextDeveloper\Commons\Common\Cache\CacheHelper;
use NextDeveloper\CRM\Database\Models\OpportunitiesPerspective;
use NextDeveloper\Commons\Http\Transformers\AbstractTransformer;
use NextDeveloper\CRM\Http\Transformers\AbstractTransformers\AbstractOpportunitiesPerspectiveTransformer;

/**
 * Class OpportunitiesPerspectiveTransformer. This class is being used to manipulate the data we are serving to the customer
 *
 * @package NextDeveloper\CRM\Http\Transformers
 */
class OpportunitiesPerspectiveTransformer extends AbstractOpportunitiesPerspectiveTransformer
{

    /**
     * @param OpportunitiesPerspective $model
     *
     * @return array
     */
    public function transform(OpportunitiesPerspective $model)
    {
        $transformed = Cache::get(
            CacheHelper::getKey('OpportunitiesPerspective', $model->uuid, 'Transformed')
        );

        if(!$transformed) {
            $transformed = parent::transform($model);

            Cache::set(
                CacheHelper::getKey('OpportunitiesPerspective', $model->uuid, 'Transformed'),
                $transformed
            );
        }

        // The generated lookup resolves the customer through the reader's role filter, so a team member opening a
        // colleague's deal on a shared pipeline got crm_account_id null (and the cache kept whatever the first reader
        // got). The deal row is already visible here; its customer's uuid is resolved without the role filter, so the
        // pipeline card can load and add the customer's notes (leo4#1543).
        if (empty($transformed['crm_account_id']) && $model->crm_account_id) {
            $transformed['crm_account_id'] = self::customerUuid((int) $model->crm_account_id);
        }

        return $transformed;
    }

    /**
     * Uuid of a visible deal's customer, without the reader's role filter. The tenant boundary (TenantScope) still
     * applies; it shows a tenant the customer of its own deals even when another tenant owns the customer's record.
     */
    public static function customerUuid(int $crmAccountId): ?string
    {
        return \NextDeveloper\CRM\Database\Models\Accounts::withoutGlobalScope(\NextDeveloper\IAM\Database\Scopes\AuthorizationScope::class)
            ->where('id', $crmAccountId)
            ->value('uuid');
    }
}
