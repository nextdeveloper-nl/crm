<?php

namespace NextDeveloper\CRM\Http\Controllers\ResponsibleReminders;

use NextDeveloper\Commons\Http\Response\ResponsableFactory;
use NextDeveloper\CRM\Http\Controllers\AbstractController;
use NextDeveloper\CRM\Http\Requests\ResponsibleReminders\ResponsibleRemindersSendRequest;
use NextDeveloper\CRM\Services\ResponsibleRemindersService;

/**
 * "Send reminder" on an opportunity: emails and notifies its responsible person right away.
 * Only validates and delegates to ResponsibleRemindersService.
 */
class ResponsibleRemindersController extends AbstractController
{
    /**
     * Who would be reminded, when the last reminder was sent and whether the caller can send one now.
     */
    public function show(string $opportunity)
    {
        return ResponsableFactory::makeResponse($this, ResponsibleRemindersService::status($opportunity));
    }

    /**
     * Sends the reminder now and records it on the opportunity.
     */
    public function store(string $opportunity, ResponsibleRemindersSendRequest $request)
    {
        $data = ResponsibleRemindersService::send($opportunity, $request->validated()['note'] ?? null);

        return ResponsableFactory::makeResponse($this, $data);
    }
}
