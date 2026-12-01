<?php

namespace NextDeveloper\CRM\Database\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use NextDeveloper\Commons\Common\Cache\Traits\CleanCache;
use NextDeveloper\Commons\Database\Traits\RunAsAdministrator;
use NextDeveloper\Commons\Database\Traits\UuidId;

/**
 * SalesTeams model: a CRM-only sales team (not the IAM team accounts).
 *
 * @package  NextDeveloper\CRM\Database\Models
 * @property integer $id
 * @property string $uuid
 * @property string $name
 * @property string $alias
 * @property string $description
 * @property integer $lead_iam_user_id
 * @property integer $iam_account_id
 * @property integer $iam_user_id
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 * @property \Carbon\Carbon $deleted_at
 */
class SalesTeams extends Model
{
    use UuidId, CleanCache, RunAsAdministrator;
    use SoftDeletes;

    public $timestamps = true;

    protected $table = 'crm_sales_teams';

    protected $guarded = [];

    protected $fillable = [
        'name',
        'alias',
        'description',
        'lead_iam_user_id',
        'iam_account_id',
        'iam_user_id',
    ];

    protected $casts = [
        'id'               => 'integer',
        'lead_iam_user_id' => 'integer',
        'iam_account_id'   => 'integer',
        'iam_user_id'      => 'integer',
        'created_at'       => 'datetime',
        'updated_at'       => 'datetime',
        'deleted_at'       => 'datetime',
    ];

    protected $dates = [
        'created_at',
        'updated_at',
        'deleted_at',
    ];
}
