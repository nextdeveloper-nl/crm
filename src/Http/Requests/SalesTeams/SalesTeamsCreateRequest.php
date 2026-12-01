<?php

namespace NextDeveloper\CRM\Http\Requests\SalesTeams;

use NextDeveloper\Commons\Http\Requests\AbstractFormRequest;

class SalesTeamsCreateRequest extends AbstractFormRequest
{

    /**
     * @return array
     */
    public function rules()
    {
        return [
            'name' => 'required|string',
            'alias' => 'nullable|string',
            'description' => 'nullable|string',
            'lead_iam_user_id' => 'nullable|exists:iam_users,uuid|uuid',
        ];
    }
    // EDIT AFTER HERE - WARNING: ABOVE THIS LINE MAY BE REGENERATED AND YOU MAY LOSE CODE
}