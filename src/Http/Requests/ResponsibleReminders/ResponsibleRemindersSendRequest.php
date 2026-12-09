<?php

namespace NextDeveloper\CRM\Http\Requests\ResponsibleReminders;

use NextDeveloper\Commons\Http\Requests\AbstractFormRequest;

/**
 * Validates a "Send reminder" to the responsible person of an opportunity. The receiver is not
 * part of the request: it is always the opportunity's responsible.
 */
class ResponsibleRemindersSendRequest extends AbstractFormRequest
{
    /**
     * @return array<string, string>
     */
    public function rules(): array
    {
        return [
            'note' => 'nullable|string|max:1000',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'note.max' => 'The note can be at most 1000 characters long.',
        ];
    }
}
