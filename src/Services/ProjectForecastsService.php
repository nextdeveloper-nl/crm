<?php

namespace NextDeveloper\CRM\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use NextDeveloper\Commons\Exceptions\NotAllowedException;
use NextDeveloper\CRM\Database\Models\ProjectForecasts;
use NextDeveloper\CRM\Database\Models\Projects;

/**
 * Remembers the forecast of every project, day by day, and the warnings sent about it.
 *
 * The numbers are calculated by the AI app (critical path, forecast finish, milestone forecasts) and handed in as
 * arrays; this service only stores and reads them. Nothing here calculates a date or asks a model for anything.
 *
 * Only projects that have a Flow pipeline (crm_projects.flow_pipeline_id) can be forecast. A project without one is
 * not covered, because the task plan is read from the pipeline.
 */
class ProjectForecastsService
{
    /**
     * The projects to forecast in a scheduled run: not deleted, with a Flow pipeline, and with the early warning on.
     * The run has no logged-in user, so every account is read and each row carries its own account and owner. The rows
     * come in chunks to keep memory flat. With $projectUuid only that project is visited (to try a run on one project).
     *
     * @param  callable(object): void  $callback  Receives id, uuid, name, iam_account_id, iam_user_id, slip_threshold_days,
     *                                            flow_pipeline_uuid and responsible_iam_user_id.
     */
    public static function eachProjectToForecast(callable $callback, int $chunk = 100, ?string $projectUuid = null): void
    {
        DB::table('crm_projects as p')
            ->join('flow_pipelines as f', 'f.id', '=', 'p.flow_pipeline_id')
            ->whereNull('p.deleted_at')
            ->whereNull('f.deleted_at')
            ->where('p.forecast_alerts_enabled', true)
            ->when($projectUuid !== null, fn ($query) => $query->where('p.uuid', $projectUuid))
            ->orderBy('p.id')
            ->select([
                'p.id', 'p.uuid', 'p.name', 'p.iam_account_id', 'p.iam_user_id', 'p.slip_threshold_days',
                'f.uuid as flow_pipeline_uuid', 'f.responsible_iam_user_id',
            ])
            ->chunkById($chunk, function ($projects) use ($callback) {
                foreach ($projects as $project) {
                    $callback($project);
                }
            }, 'p.id', 'id');
    }

    /**
     * Stores the forecast of a project for a day. Running again the same day replaces that day's forecast but keeps a
     * warning already written on it.
     *
     * The baseline is the planned finish of the first day the project had a forecast; later days copy it, so moving
     * task dates later afterwards still shows as a delay.
     *
     * @param  array<string, mixed>  $schedule  The calculator's result: forecast_status, project, milestones, slip_causes,
     *                                          critical_path, unscheduled.
     */
    public static function record(int $projectId, int $accountId, int $userId, string $date, array $schedule): ProjectForecasts
    {
        $ok = ($schedule['forecast_status']['status'] ?? null) === 'ok';

        $planned = self::moment($schedule['project']['planned_finish'] ?? null);
        $forecast = $ok ? self::moment($schedule['project']['forecast_finish'] ?? null) : null;

        $baseline = ProjectForecasts::withoutGlobalScopes()
            ->where('crm_project_id', $projectId)
            ->whereNotNull('baseline_finish')
            ->where('snapshot_date', '<>', $date)
            ->orderBy('snapshot_date')
            ->value('baseline_finish');
        $baseline = $baseline ? Carbon::parse($baseline) : ($ok ? $planned : null);

        $row = ProjectForecasts::withoutGlobalScopes()->firstOrNew(['crm_project_id' => $projectId, 'snapshot_date' => $date]);

        // A day's warning is written by markAlerted(); recording the forecast again must not erase it.
        $row->fill([
            'forecast_status' => $ok ? 'ok' : 'no_forecast',
            'planned_finish' => $planned,
            'baseline_finish' => $baseline,
            'forecast_finish' => $forecast,
            'slip_days' => $ok ? ($schedule['project']['slip_days'] ?? null) : null,
            'delay_vs_baseline_days' => $forecast && $baseline ? (int) $baseline->diffInDays($forecast, false) : null,
            'unscheduled_count' => count($schedule['unscheduled'] ?? []),
            'milestones' => $schedule['milestones'] ?? [],
            'slip_causes' => $schedule['slip_causes'] ?? [],
            'critical_path' => $schedule['critical_path'] ?? [],
            'iam_account_id' => $accountId,
            'iam_user_id' => $userId,
        ]);

        if (! $row->exists) {
            $row->uuid = (string) Str::uuid();
        }

        $row->save();

        return $row;
    }

    /**
     * What the early warning needs to decide for a day: that day's forecast, the baseline, and the forecast the last
     * warning announced (the reference the next slip is measured from).
     *
     * @return array{forecast: ?ProjectForecasts, baseline_finish: ?string, last_alert_forecast: ?string}
     */
    public static function alertContext(int $projectId, string $date): array
    {
        $today = ProjectForecasts::withoutGlobalScopes()
            ->where('crm_project_id', $projectId)
            ->where('snapshot_date', $date)
            ->first();

        $lastAlert = ProjectForecasts::withoutGlobalScopes()
            ->where('crm_project_id', $projectId)
            ->whereNotNull('alert_sent_at')
            ->whereNotNull('forecast_finish')
            ->orderByDesc('snapshot_date')
            ->first(['forecast_finish']);

        return [
            'forecast' => $today,
            'baseline_finish' => $today?->baseline_finish?->toDateString(),
            'last_alert_forecast' => $lastAlert?->forecast_finish?->toDateString(),
        ];
    }

    /**
     * Writes the warning on the day's forecast row. Call it inside the same transaction that sends the notification, so
     * a crash can neither warn twice nor lose a warning.
     *
     * @param  string  $source  ai, template or template_not_charged.
     */
    public static function markAlerted(ProjectForecasts $forecast, string $message, string $source): void
    {
        $forecast->forceFill([
            'alert_sent_at' => Carbon::now(),
            'alert_message' => $message,
            'alert_message_source' => $source,
        ])->save();
    }

    /**
     * The saved daily forecasts of a project, newest first, for the Projects page.
     *
     * @return array<int, array<string, mixed>>
     *
     * @throws NotAllowedException When the project is not visible to the caller.
     */
    public static function history(string $projectUuid, int $days = 30): array
    {
        // Scoped fetch: a project the user can not see is never returned.
        $project = Projects::where('uuid', $projectUuid)->first();

        if (! $project) {
            throw new NotAllowedException('We cannot find this project.');
        }

        return ProjectForecasts::where('crm_project_id', $project->id)
            ->orderByDesc('snapshot_date')
            ->limit(max(1, min(365, $days)))
            ->get()
            ->map(fn (ProjectForecasts $row): array => [
                'id' => $row->uuid,
                'snapshot_date' => $row->snapshot_date?->toDateString(),
                'forecast_status' => $row->forecast_status,
                'planned_finish' => $row->planned_finish?->toIso8601String(),
                'baseline_finish' => $row->baseline_finish?->toIso8601String(),
                'forecast_finish' => $row->forecast_finish?->toIso8601String(),
                'slip_days' => $row->slip_days,
                'delay_vs_baseline_days' => $row->delay_vs_baseline_days,
                'unscheduled_count' => $row->unscheduled_count,
                'milestones' => $row->milestones ?? [],
                'slip_causes' => $row->slip_causes ?? [],
                'critical_path' => $row->critical_path ?? [],
                'alert_sent_at' => $row->alert_sent_at?->toIso8601String(),
                'alert_message' => $row->alert_message,
                'alert_message_source' => $row->alert_message_source,
            ])
            ->all();
    }

    private static function moment(?string $date): ?Carbon
    {
        return $date ? Carbon::parse(substr($date, 0, 10), 'UTC')->startOfDay() : null;
    }
}
