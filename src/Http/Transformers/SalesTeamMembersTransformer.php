<?php

namespace NextDeveloper\CRM\Http\Transformers;

use Illuminate\Support\Facades\Cache;
use NextDeveloper\Commons\Common\Cache\CacheHelper;
use NextDeveloper\CRM\Database\Models\SalesTeamMembers;
use NextDeveloper\Commons\Http\Transformers\AbstractTransformer;
use NextDeveloper\CRM\Http\Transformers\AbstractTransformers\AbstractSalesTeamMembersTransformer;

/**
 * Class SalesTeamMembersTransformer. This class is being used to manipulate the data we are serving to the customer
 *
 * @package NextDeveloper\CRM\Http\Transformers
 */
class SalesTeamMembersTransformer extends AbstractSalesTeamMembersTransformer
{

    /**
     * @param SalesTeamMembers $model
     *
     * @return array
     */
    public function transform(SalesTeamMembers $model)
    {
        $transformed = Cache::get(
            CacheHelper::getKey('SalesTeamMembers', $model->uuid, 'Transformed')
        );

        if($transformed) {
            return $transformed;
        }

        $transformed = parent::transform($model);

        Cache::set(
            CacheHelper::getKey('SalesTeamMembers', $model->uuid, 'Transformed'),
            $transformed
        );

        return $transformed;
    }
}
