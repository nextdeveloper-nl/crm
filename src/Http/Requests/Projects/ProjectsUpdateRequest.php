<?php

namespace NextDeveloper\CRM\Http\Requests\Projects;

use NextDeveloper\Commons\Http\Requests\AbstractFormRequest;

class ProjectsUpdateRequest extends AbstractFormRequest
{

    /**
     * @return array
     */
    public function rules()
    {
        return [
            'name' => 'nullable|string',
        'url' => 'nullable|string',
        'project_id' => 'nullable|string',
        'token' => 'nullable|string',
        'remove_token' => 'sometimes|boolean',
        'crm_account_id' => 'nullable|exists:crm_accounts,uuid|uuid',
        'crm_opportunity_id' => 'nullable|exists:crm_opportunities,uuid|uuid',
        'description' => 'nullable|string',
        'status' => 'nullable|string|in:not_started,in_progress,at_risk,done',
        'start_date' => 'nullable|date',
        'due_date' => 'nullable|date|after_or_equal:start_date',
        'sort_order' => 'nullable|integer',
        'slip_threshold_days' => 'nullable|integer|min:1|max:60',
        'forecast_alerts_enabled' => 'sometimes|boolean',
        ];
    }
    // EDIT AFTER HERE - WARNING: ABOVE THIS LINE MAY BE REGENERATED AND YOU MAY LOSE CODE
}