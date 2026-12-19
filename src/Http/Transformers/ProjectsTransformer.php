<?php

namespace NextDeveloper\CRM\Http\Transformers;

use Illuminate\Support\Facades\Cache;
use NextDeveloper\Commons\Common\Cache\CacheHelper;
use NextDeveloper\CRM\Database\Models\Accounts;
use NextDeveloper\CRM\Database\Models\Opportunities;
use NextDeveloper\CRM\Database\Models\Projects;
use NextDeveloper\IAM\Database\Models\Accounts as IamAccounts;
use NextDeveloper\IAM\Database\Models\Users;
use NextDeveloper\Commons\Http\Transformers\AbstractTransformer;
use NextDeveloper\CRM\Http\Transformers\AbstractTransformers\AbstractProjectsTransformer;

/**
 * Class ProjectsTransformer. This class is being used to manipulate the data we are serving to the customer
 *
 * @package NextDeveloper\CRM\Http\Transformers
 */
class ProjectsTransformer extends AbstractProjectsTransformer
{

    /**
     * @param Projects $model
     *
     * @return array
     */
    public function transform(Projects $model)
    {
        $transformed = Cache::get(
            CacheHelper::getKey('Projects', $model->uuid, 'Transformed')
        );

        if($transformed) {
            return $transformed;
        }

        // We build the payload here instead of calling parent::transform():
        //  - the generated parent exposes the external provider `token` (a secret) in every API response
        //  - the generated parent resolves `project_id` through a non-existent model class, but project_id is
        //    the external provider's id (plain text), not a reference to another table
        $crmAccount = Accounts::where('id', $model->crm_account_id)->first();
        $iamUser = Users::where('id', $model->iam_user_id)->first();
        $iamAccount = IamAccounts::where('id', $model->iam_account_id)->first();
        $crmOpportunity = Opportunities::where('id', $model->crm_opportunity_id)->first();
        // The project's own flow pipeline: its stages are the board columns, its tasks the cards.
        $flowPipeline = $model->flow_pipeline_id
            ? \NextDeveloper\Flow\Database\Models\Pipelines::withoutGlobalScopes()->where('id', $model->flow_pipeline_id)->first(['uuid'])
            : null;

        $transformed = $this->buildPayload(
            [
                'id'                 => $model->uuid,
                'name'               => $model->name,
                'url'                => $model->url,
                'project_id'         => $model->project_id,
                // The token itself is write-only; clients only learn whether one is set.
                'has_token'          => $model->has_token,
                'crm_account_id'     => $crmAccount ? $crmAccount->uuid : null,
                'iam_user_id'        => $iamUser ? $iamUser->uuid : null,
                'iam_account_id'     => $iamAccount ? $iamAccount->uuid : null,
                'created_at'         => $model->created_at,
                'updated_at'         => $model->updated_at,
                'deleted_at'         => $model->deleted_at,
                'crm_opportunity_id' => $crmOpportunity ? $crmOpportunity->uuid : null,
                'flow_pipeline_id'   => $flowPipeline?->uuid,
                'description'        => $model->description,
                'status'             => $model->status,
                'start_date'         => $model->start_date,
                'due_date'           => $model->due_date,
                'progress'           => (int) $model->progress,
                'sort_order'         => (int) $model->sort_order,
                // start_date and due_date are computed from the project's tasks once it has any; only an empty project is edited by hand.
                'dates_computed'     => (\NextDeveloper\CRM\Services\ProjectBoardService::taskCounts([$model->id])[$model->id]['task_count'] ?? 0) > 0,
                // Early warning on a slipping forecast (only projects with a Flow pipeline are covered).
                'slip_threshold_days'     => $model->slip_threshold_days,
                'forecast_alerts_enabled' => (bool) $model->forecast_alerts_enabled,
                // Names for the board card and the table, so the panel needs no extra lookups.
                'crm_account_name'   => $crmAccount ? \Illuminate\Support\Facades\DB::table('iam_accounts')->where('id', $crmAccount->iam_account_id)->value('name') : null,
                'iam_user_name'      => $iamUser ? (trim($iamUser->name.' '.$iamUser->surname) ?: $iamUser->email) : null,
                'crm_opportunity_name' => $crmOpportunity?->name,
            ] + (\NextDeveloper\CRM\Services\ProjectBoardService::taskCounts([$model->id])[$model->id]
                ?? ['task_count' => 0, 'open_task_count' => 0, 'delayed_task_count' => 0])
        );

        Cache::set(
            CacheHelper::getKey('Projects', $model->uuid, 'Transformed'),
            $transformed
        );

        return $transformed;
    }
}
