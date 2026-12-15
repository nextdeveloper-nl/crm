<?php

namespace NextDeveloper\CRM\Database\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Model;
use NextDeveloper\Commons\Database\Traits\Filterable;
use NextDeveloper\CRM\Database\Observers\AccountsObserver;
use NextDeveloper\Commons\Database\Traits\UuidId;
use NextDeveloper\Commons\Common\Cache\Traits\CleanCache;
use NextDeveloper\Commons\Database\Traits\Taggable;
use NextDeveloper\Commons\Database\Traits\HasStates;
use NextDeveloper\Commons\Database\Traits\RunAsAdministrator;
use NextDeveloper\Commons\Database\Traits\HasObject;

/**
 * Accounts model.
 *
 * @package  NextDeveloper\CRM\Database\Models
 * @property integer $id
 * @property string $uuid
 * @property integer $iam_account_id
 * @property boolean $is_paying_customer
 * @property integer $risk_level
 * @property integer $common_city_id
 * @property string $position
 * @property array $tags
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 * @property \Carbon\Carbon $deleted_at
 * @property string $additional_information
 * @property boolean $is_suspended
 * @property boolean $is_service_enabled
 * @property boolean $is_disabled
 * @property string $disabling_reason
 * @property string $suspension_reason
 * @property integer $technology_rank
 * @property boolean $is_sdr_qualified
 * @property boolean $is_sdr_qualification_required
 * @property string $disqualification_reason
 * @property string $office_phone_number
 * @property string $office_phone_extension
 * @property $sdr_questionaire
 * @property string $office_email
 * @property integer $owner_iam_account_id Tenant (iam_accounts.id) that owns this CRM record
 * @property boolean $is_created_by_owner The owner created the customer's iam_account (grants visibility of its people)
 * @property array $company_profile Enriched company profile (AI / LeadOcean), null = never enriched (leo4#1470)
 */
class Accounts extends Model
{
    use Filterable, UuidId, CleanCache, Taggable, HasStates, RunAsAdministrator, HasObject;
    use SoftDeletes;

    public $timestamps = true;

    protected $table = 'crm_accounts';


    /**
     @var array
     */
    protected $guarded = [];

    protected $fillable = [
            'iam_account_id',
            'owner_iam_account_id',
            'is_created_by_owner',
            'is_paying_customer',
            'risk_level',
            'common_city_id',
            'position',
            'tags',
            'additional_information',
            'is_suspended',
            'is_service_enabled',
            'is_disabled',
            'disabling_reason',
            'suspension_reason',
            'technology_rank',
            'is_sdr_qualified',
            'is_sdr_qualification_required',
            'disqualification_reason',
            'office_phone_number',
            'office_phone_extension',
            'sdr_questionaire',
            'office_email',
            'company_profile',
    ];

    /**
      Here we have the fulltext fields. We can use these for fulltext search if enabled.
     */
    protected $fullTextFields = [

    ];

    /**
     @var array
     */
    protected $appends = [

    ];

    /**
     We are casting fields to objects so that we can work on them better
     *
     @var array
     */
    protected $casts = [
    'id' => 'integer',
    'is_paying_customer' => 'boolean',
    'risk_level' => 'integer',
    'common_city_id' => 'integer',
    'position' => 'string',
    'tags' => \NextDeveloper\Commons\Database\Casts\TextArray::class,
    'created_at' => 'datetime',
    'updated_at' => 'datetime',
    'deleted_at' => 'datetime',
    'additional_information' => 'string',
    'is_suspended' => 'boolean',
    'is_service_enabled' => 'boolean',
    'is_disabled' => 'boolean',
    'disabling_reason' => 'string',
    'suspension_reason' => 'string',
    'technology_rank' => 'integer',
    'is_sdr_qualified' => 'boolean',
    'is_sdr_qualification_required' => 'boolean',
    'disqualification_reason' => 'string',
    'office_phone_number' => 'string',
    'office_phone_extension' => 'string',
    'sdr_questionaire' => 'array',
    'office_email' => 'string',
    'company_profile' => 'array',
    ];

    /**
     We are casting data fields.
     *
     @var array
     */
    protected $dates = [
    'created_at',
    'updated_at',
    'deleted_at',
    ];

    /**
     @var array
     */
    protected $with = [

    ];

    /**
     @var int
     */
    protected $perPage = 20;

    /**
     @return void
     */
    public static function boot()
    {
        parent::boot();

        //  We create and add Observer even if we wont use it.
        parent::observe(AccountsObserver::class);

        self::registerScopes();
    }

    public static function registerScopes()
    {
        $globalScopes = config('crm.scopes.global');
        $modelScopes = config('crm.scopes.crm_accounts');

        if(!$modelScopes) { $modelScopes = [];
        }
        if (!$globalScopes) { $globalScopes = [];
        }

        $scopes = array_merge(
            $globalScopes,
            $modelScopes
        );

        if($scopes) {
            foreach ($scopes as $scope) {
                static::addGlobalScope(app($scope));
            }
        }
    }

    // EDIT AFTER HERE - WARNING: ABOVE THIS LINE MAY BE REGENERATED AND YOU MAY LOSE CODE





















































}
