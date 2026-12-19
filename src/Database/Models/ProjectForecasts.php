<?php

namespace NextDeveloper\CRM\Database\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The forecast of one project on one day: forecast finish, milestone forecasts, slip causes, and the warning that was
 * sent that day, if any.
 *
 * Hand-written rather than generated: it is only read and written through ProjectForecastsService, which finds the
 * project through the caller's scope first, so it carries no observer or authorization scope of its own. Only the tenant
 * boundary is added (the same as TaskDependencies).
 *
 * @property integer $id
 * @property string $uuid
 * @property integer $crm_project_id
 * @property \Carbon\Carbon $snapshot_date
 * @property string $forecast_status
 * @property \Carbon\Carbon $planned_finish
 * @property \Carbon\Carbon $baseline_finish
 * @property \Carbon\Carbon $forecast_finish
 * @property integer $slip_days
 * @property integer $delay_vs_baseline_days
 * @property integer $unscheduled_count
 * @property array $milestones
 * @property array $slip_causes
 * @property array $critical_path
 * @property \Carbon\Carbon $alert_sent_at
 * @property string $alert_message
 * @property string $alert_message_source
 * @property integer $iam_account_id
 * @property integer $iam_user_id
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 * @property \Carbon\Carbon $deleted_at
 */
class ProjectForecasts extends Model
{
    use SoftDeletes;

    protected $table = 'crm_project_forecasts';

    /**
     * Multi-tenancy: a tenant only sees the forecasts of its own projects. The platform account (the scheduled run)
     * is not restricted by TenantScope.
     */
    protected static function booted(): void
    {
        static::addGlobalScope(new \NextDeveloper\CRM\Database\Scopes\TenantScope());
    }

    protected $fillable = [
        'crm_project_id',
        'snapshot_date',
        'forecast_status',
        'planned_finish',
        'baseline_finish',
        'forecast_finish',
        'slip_days',
        'delay_vs_baseline_days',
        'unscheduled_count',
        'milestones',
        'slip_causes',
        'critical_path',
        'alert_sent_at',
        'alert_message',
        'alert_message_source',
        'iam_account_id',
        'iam_user_id',
    ];

    protected $casts = [
        'id' => 'integer',
        'crm_project_id' => 'integer',
        'snapshot_date' => 'date',
        'planned_finish' => 'datetime',
        'baseline_finish' => 'datetime',
        'forecast_finish' => 'datetime',
        'slip_days' => 'integer',
        'delay_vs_baseline_days' => 'integer',
        'unscheduled_count' => 'integer',
        'milestones' => 'array',
        'slip_causes' => 'array',
        'critical_path' => 'array',
        'alert_sent_at' => 'datetime',
        'iam_account_id' => 'integer',
        'iam_user_id' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Projects::class, 'crm_project_id');
    }
}
