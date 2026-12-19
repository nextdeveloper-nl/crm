<?php

namespace NextDeveloper\CRM\Database\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use NextDeveloper\Commons\Database\Traits\HasStates;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Model;
use NextDeveloper\Commons\Database\Traits\Filterable;
use NextDeveloper\CRM\Database\Observers\ProjectsObserver;
use NextDeveloper\Commons\Database\Traits\UuidId;
use NextDeveloper\Commons\Common\Cache\Traits\CleanCache;
use NextDeveloper\Commons\Database\Traits\Taggable;
use NextDeveloper\Commons\Database\Traits\RunAsAdministrator;
use NextDeveloper\Commons\Database\Traits\HasObject;

/**
 * Projects model.
 *
 * @package  NextDeveloper\CRM\Database\Models
 * @property integer $id
 * @property string $uuid
 * @property string $name
 * @property string $url
 * @property string $project_id
 * @property string $token
 * @property integer $crm_account_id
 * @property integer $iam_user_id
 * @property integer $iam_account_id
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 * @property \Carbon\Carbon $deleted_at
 * @property integer $crm_opportunity_id
 * @property string $description
 * @property string $status
 * @property \Carbon\Carbon $start_date
 * @property \Carbon\Carbon $due_date
 * @property integer $progress
 * @property integer $sort_order
 */
class Projects extends Model
{
    use Filterable, UuidId, CleanCache, Taggable, HasStates, RunAsAdministrator, HasObject;
    use SoftDeletes;

    public $timestamps = true;

    protected $table = 'crm_projects';


    /**
     @var array
     */
    protected $guarded = [];

    protected $fillable = [
            'name',
            'url',
            'project_id',
            'token',
            'crm_account_id',
            'iam_user_id',
            'iam_account_id',
            'crm_opportunity_id',
            'description',
            'status',
            'start_date',
            'due_date',
            'progress',
            'sort_order',
            'flow_pipeline_id',
            'slip_threshold_days',
            'forecast_alerts_enabled',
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
    'name' => 'string',
    'url' => 'string',
    'project_id' => 'string',
    'token' => 'string',
    'crm_account_id' => 'integer',
    'created_at' => 'datetime',
    'updated_at' => 'datetime',
    'deleted_at' => 'datetime',
    'crm_opportunity_id' => 'integer',
    'description' => 'string',
    'status' => 'string',
    'start_date' => 'datetime',
    'due_date' => 'datetime',
    'progress' => 'integer',
    'sort_order' => 'integer',
    'flow_pipeline_id' => 'integer',
    'slip_threshold_days' => 'integer',
    'forecast_alerts_enabled' => 'boolean',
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
    'start_date',
    'due_date',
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
        parent::observe(ProjectsObserver::class);

        self::registerScopes();
    }

    public static function registerScopes()
    {
        $globalScopes = config('crm.scopes.global');
        $modelScopes = config('crm.scopes.crm_projects');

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

    /**
     * The external provider token is a secret: encrypted at rest and never serialized.
     * Done here (not in $casts / $hidden above) so regenerating the model keeps it.
     *
     * @return array<string, string>
     */
    public function getCasts()
    {
        return array_merge(parent::getCasts(), ['token' => 'encrypted']);
    }

    /**
     * @return array<int, string>
     */
    public function getHidden()
    {
        return array_values(array_unique(array_merge(parent::getHidden(), ['token'])));
    }

    public const STATUSES = ['not_started', 'in_progress', 'at_risk', 'done'];

    /**
     * Tasks of the project: crm_tasks points at it through object_type / object_id.
     */
    public function tasks(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Tasks::class, 'object_id')->where('object_type', self::class);
    }

    /**
     * Whether a token is stored, without decrypting it.
     */
    public function getHasTokenAttribute(): bool
    {
        return filled($this->attributes['token'] ?? null);
    }
}
