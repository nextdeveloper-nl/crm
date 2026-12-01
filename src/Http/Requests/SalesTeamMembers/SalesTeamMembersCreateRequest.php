<?php

namespace NextDeveloper\CRM\Http\Requests\SalesTeamMembers;

use NextDeveloper\Commons\Http\Requests\AbstractFormRequest;

class SalesTeamMembersCreateRequest extends AbstractFormRequest
{

    /**
     * @return array
     */
    public function rules()
    {
        return [
            'crm_sales_team_id' => 'required|exists:crm_sales_teams,uuid|uuid',
            'member_iam_user_id' => 'required|exists:iam_users,uuid|uuid',
        ];
    }
    // EDIT AFTER HERE - WARNING: ABOVE THIS LINE MAY BE REGENERATED AND YOU MAY LOSE CODE
}