<?php

namespace NextDeveloper\CRM\Http\Transformers;

use Illuminate\Support\Facades\Cache;
use NextDeveloper\Commons\Common\Cache\CacheHelper;
use NextDeveloper\CRM\Database\Models\Opportunities;
use NextDeveloper\Commons\Http\Transformers\AbstractTransformer;
use NextDeveloper\CRM\Http\Transformers\AbstractTransformers\AbstractOpportunitiesTransformer;

/**
 * Class OpportunitiesTransformer. This class is being used to manipulate the data we are serving to the customer
 *
 * @package NextDeveloper\CRM\Http\Transformers
 */
class OpportunitiesTransformer extends AbstractOpportunitiesTransformer
{

    /**
     * @param Opportunities $model
     *
     * @return array
     */
    public function transform(Opportunities $model)
    {
        $transformed = Cache::get(
            CacheHelper::getKey('Opportunities', $model->uuid, 'Transformed')
        );

        if(!$transformed) {
            $transformed = parent::transform($model);

            Cache::set(
                CacheHelper::getKey('Opportunities', $model->uuid, 'Transformed'),
                $transformed
            );
        }

        // Same as the perspective transformer: the generated lookup goes through the reader's role filter, so a deal
        // whose customer the reader's role does not list came back with crm_account_id null (leo4#1543).
        if (empty($transformed['crm_account_id']) && $model->crm_account_id) {
            $transformed['crm_account_id'] = OpportunitiesPerspectiveTransformer::customerUuid((int) $model->crm_account_id);
        }

        return $transformed;
    }
}
