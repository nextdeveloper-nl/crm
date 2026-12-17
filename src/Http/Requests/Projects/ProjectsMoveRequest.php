<?php

namespace NextDeveloper\CRM\Http\Requests\Projects;

use NextDeveloper\Commons\Http\Requests\AbstractFormRequest;

/**
 * Moving a project card on the board: its column and its place in the column.
 */
class ProjectsMoveRequest extends AbstractFormRequest
{
    /**
     * @return array<string, string>
     */
    public function rules(): array
    {
        return [
            'status'     => 'required|string|in:not_started,in_progress,at_risk,done',
            'sort_order' => 'nullable|integer',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.in' => 'The status must be one of not_started, in_progress, at_risk or done.',
        ];
    }
}
