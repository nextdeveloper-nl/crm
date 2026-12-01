<?php

namespace NextDeveloper\CRM\Http\Transformers;

use Illuminate\Support\Facades\Cache;
use NextDeveloper\Commons\Common\Cache\CacheHelper;
use NextDeveloper\CRM\Database\Models\SalesTeams;
use NextDeveloper\Commons\Http\Transformers\AbstractTransformer;
use NextDeveloper\CRM\Http\Transformers\AbstractTransformers\AbstractSalesTeamsTransformer;

/**
 * Class SalesTeamsTransformer. This class is being used to manipulate the data we are serving to the customer
 *
 * @package NextDeveloper\CRM\Http\Transformers
 */
class SalesTeamsTransformer extends AbstractSalesTeamsTransformer
{

    /**
     * @param SalesTeams $model
     *
     * @return array
     */
    public function transform(SalesTeams $model)
    {
        $transformed = Cache::get(
            CacheHelper::getKey('SalesTeams', $model->uuid, 'Transformed')
        );

        if($transformed) {
            return $transformed;
        }

        $transformed = parent::transform($model);

        Cache::set(
            CacheHelper::getKey('SalesTeams', $model->uuid, 'Transformed'),
            $transformed
        );

        return $transformed;
    }
}
