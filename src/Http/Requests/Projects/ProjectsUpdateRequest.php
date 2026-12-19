<?php

namespace NextDeveloper\CRM\Http\Requests\Projects;

use Illuminate\Support\Carbon;
use NextDeveloper\Commons\Http\Requests\AbstractFormRequest;
use NextDeveloper\CRM\Database\Models\Projects;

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

    /**
     * The rule `after_or_equal:start_date` only works when both dates are sent. When just one of them is sent, it has
     * to be compared with the date stored on the project, otherwise the database check constraint
     * (crm_projects_schedule_order_check) rejects the update and the client gets a 500 with the SQL error.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if ($validator->errors()->hasAny(['start_date', 'due_date'])) {
                return;
            }

            $hasStart = $this->has('start_date');
            $hasDue = $this->has('due_date');

            if ($hasStart === $hasDue) {
                // Neither is sent, or both are (the rule above compared them).
                return;
            }

            $project = Projects::where('uuid', $this->route('crm_projects'))->first(['start_date', 'due_date']);

            if (!$project) {
                return;
            }

            $field = self::scheduleOrderError(
                $hasStart ? $this->input('start_date') : $project->start_date,
                $hasDue ? $this->input('due_date') : $project->due_date,
                $hasStart ? 'start_date' : 'due_date'
            );

            if ($field) {
                $validator->errors()->add($field['field'], $field['message']);
            }
        });
    }

    /**
     * Compares the start and due date (either may be empty) and returns the error to show on the field that was sent,
     * or null when the order is fine.
     *
     * @param  mixed  $start  Start date as a string, a date object or null.
     * @param  mixed  $due  Due date as a string, a date object or null.
     * @param  string  $sentField  The field the client sent: start_date or due_date.
     * @return array{field: string, message: string}|null
     */
    public static function scheduleOrderError(mixed $start, mixed $due, string $sentField): ?array
    {
        if (blank($start) || blank($due)) {
            return null;
        }

        if (Carbon::parse($due)->lt(Carbon::parse($start))) {
            return $sentField === 'start_date'
                ? ['field' => 'start_date', 'message' => 'The start date must be on or before the due date of the project.']
                : ['field' => 'due_date', 'message' => 'The due date must be on or after the start date of the project.'];
        }

        return null;
    }
}