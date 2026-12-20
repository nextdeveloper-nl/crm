<?php

namespace NextDeveloper\CRM\Http\Transformers;

use Illuminate\Support\Facades\Cache;
use NextDeveloper\Commons\Common\Cache\CacheHelper;
use NextDeveloper\CRM\Database\Models\Tasks;
use NextDeveloper\Commons\Http\Transformers\AbstractTransformer;
use NextDeveloper\CRM\Http\Transformers\AbstractTransformers\AbstractTasksTransformer;

/**
 * Class TasksTransformer. This class is being used to manipulate the data we are serving to the customer
 *
 * @package NextDeveloper\CRM\Http\Transformers
 */
class TasksTransformer extends AbstractTasksTransformer
{

    /**
     * @param Tasks $model
     *
     * @return array
     */
    public function transform(Tasks $model)
    {
        $transformed = Cache::get(
            CacheHelper::getKey('Tasks', $model->uuid, 'Transformed')
        );

        if($transformed) {
            return $this->withDelayState($transformed, $model);
        }

        $transformed = parent::transform($model);

        if($model->object_type) {
            $object = $model->getObject();

            $transformed['object_type'] = $model->object_type;
            $transformed['object_id'] = $object ? $object->uuid : null;

            // The All Tasks list shows the project (and its customer) next to each task.
            if ($object instanceof \NextDeveloper\CRM\Database\Models\Projects) {
                // crm_accounts has no name of its own: it is the customer's IAM account name.
                $customer = \Illuminate\Support\Facades\DB::table('crm_accounts')
                    ->join('iam_accounts', 'iam_accounts.id', '=', 'crm_accounts.iam_account_id')
                    ->where('crm_accounts.id', $object->crm_account_id)
                    ->first(['crm_accounts.uuid', 'iam_accounts.name']);

                $transformed['project'] = ['id' => $object->uuid, 'name' => $object->name, 'status' => $object->status];
                $transformed['crm_account'] = $customer ? ['id' => $customer->uuid, 'name' => $customer->name] : null;
            }
        }

        Cache::set(
            CacheHelper::getKey('Tasks', $model->uuid, 'Transformed'),
            $transformed
        );

        return $this->withDelayState($transformed, $model);
    }

    /**
     * is_delayed is only maintained by ProjectBoardService::refreshStatuses() for project tasks, so every
     * other open task past its due date reported false. We derive it here from due_date and is_finished
     * instead, and do it after the cache read so a cached payload never serves a stale flag.
     *
     * @param array $transformed
     * @param Tasks $model
     *
     * @return array
     */
    private function withDelayState(array $transformed, Tasks $model): array
    {
        $late = !$model->is_finished && $model->due_date && $model->due_date->isPast();

        $transformed['is_delayed'] = (bool) $model->is_delayed || $late;

        return $transformed;
    }
}
