<?php

namespace NextDeveloper\CRM\Database\Filters;

use Illuminate\Database\Eloquent\Builder;
use NextDeveloper\Commons\Database\Filters\AbstractQueryFilter;
                    

/**
 * This class automatically puts where clause on database so that use can filter
 * data returned from the query.
 */
class ProjectsQueryFilter extends AbstractQueryFilter
{

    /**
     * @var Builder
     */
    protected $builder;
    
    public function name($value)
    {
        return $this->builder->where('name', 'ilike', '%' . $value . '%');
    }

        
    public function url($value)
    {
        return $this->builder->where('url', 'ilike', '%' . $value . '%');
    }

        
    public function projectId($value)
    {
        return $this->builder->where('project_id', 'ilike', '%' . $value . '%');
    }

        //  This is an alias function of projectId
    public function project_id($value)
    {
        return $this->projectId($value);
    }
        
    // token is a secret: filtering on it would let a caller recover it character by character, so this is a no-op.
    public function token($value)
    {
        return $this->builder;
    }

    
    public function createdAtStart($date)
    {
        return $this->builder->where('created_at', '>=', $date);
    }

    public function createdAtEnd($date)
    {
        return $this->builder->where('created_at', '<=', $date);
    }

    //  This is an alias function of createdAt
    public function created_at_start($value)
    {
        return $this->createdAtStart($value);
    }

    //  This is an alias function of createdAt
    public function created_at_end($value)
    {
        return $this->createdAtEnd($value);
    }

    public function updatedAtStart($date)
    {
        return $this->builder->where('updated_at', '>=', $date);
    }

    public function updatedAtEnd($date)
    {
        return $this->builder->where('updated_at', '<=', $date);
    }

    //  This is an alias function of updatedAt
    public function updated_at_start($value)
    {
        return $this->updatedAtStart($value);
    }

    //  This is an alias function of updatedAt
    public function updated_at_end($value)
    {
        return $this->updatedAtEnd($value);
    }

    public function deletedAtStart($date)
    {
        return $this->builder->where('deleted_at', '>=', $date);
    }

    public function deletedAtEnd($date)
    {
        return $this->builder->where('deleted_at', '<=', $date);
    }

    //  This is an alias function of deletedAt
    public function deleted_at_start($value)
    {
        return $this->deletedAtStart($value);
    }

    //  This is an alias function of deletedAt
    public function deleted_at_end($value)
    {
        return $this->deletedAtEnd($value);
    }

    public function crmAccountId($value)
    {
            $crmAccount = \NextDeveloper\CRM\Database\Models\Accounts::where('uuid', $value)->first();

        if($crmAccount) {
            return $this->builder->where('crm_account_id', '=', $crmAccount->id);
        }
    }

        //  This is an alias function of crmAccount
    public function crm_account_id($value)
    {
        return $this->crmAccount($value);
    }
    
    public function iamUserId($value)
    {
            $iamUser = \NextDeveloper\IAM\Database\Models\Users::where('uuid', $value)->first();

        if($iamUser) {
            return $this->builder->where('iam_user_id', '=', $iamUser->id);
        }
    }

    
    public function iamAccountId($value)
    {
            $iamAccount = \NextDeveloper\IAM\Database\Models\Accounts::where('uuid', $value)->first();

        if($iamAccount) {
            return $this->builder->where('iam_account_id', '=', $iamAccount->id);
        }
    }

    
    public function crmOpportunityId($value)
    {
            $crmOpportunity = \NextDeveloper\CRM\Database\Models\Opportunities::where('uuid', $value)->first();

        if($crmOpportunity) {
            return $this->builder->where('crm_opportunity_id', '=', $crmOpportunity->id);
        }
    }

        //  This is an alias function of crmOpportunity
    public function crm_opportunity_id($value)
    {
        return $this->crmOpportunity($value);
    }
    
    // EDIT AFTER HERE - WARNING: ABOVE THIS LINE MAY BE REGENERATED AND YOU MAY LOSE CODE

    /**
     * The project of a flow pipeline: ?flow_pipeline_id=<pipeline uuid>.
     */
    public function flowPipelineId($value)
    {
        $flowPipeline = \NextDeveloper\Flow\Database\Models\Pipelines::where('uuid', $value)->first();

        return $this->builder->where('flow_pipeline_id', '=', $flowPipeline?->id ?? 0);
    }

    //  Alias of flowPipelineId
    public function flow_pipeline_id($value)
    {
        return $this->flowPipelineId($value);
    }

    public function status($value)
    {
        $statuses = array_intersect(explode(',', (string) $value), \NextDeveloper\CRM\Database\Models\Projects::STATUSES);

        return $this->builder->whereIn('status', $statuses ?: ['']);
    }

    public function dueDateStart($date)
    {
        return $this->builder->where('due_date', '>=', $date);
    }

    public function dueDateEnd($date)
    {
        return $this->builder->where('due_date', '<=', $date);
    }

    public function due_date_start($value)
    {
        return $this->dueDateStart($value);
    }

    public function due_date_end($value)
    {
        return $this->dueDateEnd($value);
    }



















































}
