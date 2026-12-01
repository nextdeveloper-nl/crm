<?php

namespace NextDeveloper\CRM\Database\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use NextDeveloper\Commons\Common\Cache\Traits\CleanCache;
use NextDeveloper\Commons\Database\Traits\RunAsAdministrator;
use NextDeveloper\Commons\Database\Traits\UuidId;

/**
 * SalesTeamMembers model: who sits in a CRM sales team.
 *
 * @package  NextDeveloper\CRM\Database\Models
 * @property integer $id
 * @property string $uuid
 * @property integer $crm_sales_team_id
 * @property integer $member_iam_user_id
 * @property integer $iam_account_id
 * @property integer $iam_user_id
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 * @property \Carbon\Carbon $deleted_at
 */
class SalesTeamMembers extends Model
{
    use UuidId, CleanCache, RunAsAdministrator;
    use SoftDeletes;

    public $timestamps = true;

    protected $table = 'crm_sales_team_members';

    protected $guarded = [];

    protected $fillable = [
        'crm_sales_team_id',
        'member_iam_user_id',
        'iam_account_id',
        'iam_user_id',
    ];

    protected $casts = [
        'id'                 => 'integer',
        'crm_sales_team_id'  => 'integer',
        'member_iam_user_id' => 'integer',
        'iam_account_id'     => 'integer',
        'iam_user_id'        => 'integer',
        'created_at'         => 'datetime',
        'updated_at'         => 'datetime',
        'deleted_at'         => 'datetime',
    ];

    protected $dates = [
        'created_at',
        'updated_at',
        'deleted_at',
    ];
}
