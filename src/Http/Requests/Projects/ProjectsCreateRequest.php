<?php

namespace NextDeveloper\CRM\Http\Requests\Projects;

use NextDeveloper\Commons\Http\Requests\AbstractFormRequest;

class ProjectsCreateRequest extends AbstractFormRequest
{

    /**
     * @return array
     */
    public function rules()
    {
        return [
            'name' => 'required|string',
        // url is optional: customers are not forced to attach a URL to a project
        'url' => 'nullable|string',
        'project_id' => 'nullable|string',
        'token' => 'nullable|string',
        'crm_account_id' => 'required|exists:crm_accounts,uuid|uuid',
        'crm_opportunity_id' => 'nullable|exists:crm_opportunities,uuid|uuid',
        'description' => 'nullable|string',
        'status' => 'nullable|string|in:not_started,in_progress,at_risk,done',
        'start_date' => 'nullable|date',
        'due_date' => 'nullable|date|after_or_equal:start_date',
        'sort_order' => 'nullable|integer',
        // Optional pipeline template (flow.pipeline_templates, kind project); defaults to config crm.project_flow_template.
        'flow_template_id' => 'nullable|string',
        ];
    }
    // EDIT AFTER HERE - WARNING: ABOVE THIS LINE MAY BE REGENERATED AND YOU MAY LOSE CODE
}