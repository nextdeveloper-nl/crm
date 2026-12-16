<?php

namespace NextDeveloper\CRM\Services;

use NextDeveloper\CRM\Services\AbstractServices\AbstractNotesService;

/**
 * This class is responsible from managing the data for Notes
 *
 * Class NotesService.
 *
 * @package NextDeveloper\CRM\Database\Models
 */
class NotesService extends AbstractNotesService
{

    // EDIT AFTER HERE - WARNING: ABOVE THIS LINE MAY BE REGENERATED AND YOU MAY LOSE CODE

    /**
     * Multi-tenancy: the CRM account (and opportunity) a record is attached to must be visible to the caller;
     * otherwise a tenant could plant records into another tenant's account.
     */
    public static function create(array $data)
    {
        // A team member may add a note to the customer of a colleague's deal on a pipeline of the account
        // (leo4#1543), although that customer is not in their own customer list. The id is resolved here, because
        // both the visibility guard and the generated uuid lookup only see the caller's own customers.
        $sharedCustomerId = \NextDeveloper\CRM\Helpers\SharedPipelineHelper::sharedCustomerId($data['crm_account_id'] ?? null);

        if ($sharedCustomerId !== null) {
            unset($data['crm_account_id']);
            $data = \NextDeveloper\CRM\Helpers\TenantHelper::guardWrite($data);
            $data['crm_account_id'] = $sharedCustomerId;

            return parent::create($data);
        }

        return parent::create(\NextDeveloper\CRM\Helpers\TenantHelper::guardWrite($data));
    }

    /** Re-parenting onto an account / opportunity the caller cannot see is refused. */
    public static function update($id, array $data)
    {
        return parent::update($id, \NextDeveloper\CRM\Helpers\TenantHelper::guardWrite($data));
    }
}