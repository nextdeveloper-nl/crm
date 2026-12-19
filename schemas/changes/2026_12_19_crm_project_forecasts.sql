-- PostgreSQL
-- Project forecast and early warning on slip (leo4 pm-ai).
--
-- crm_projects gains two settings of the early warning:
--   slip_threshold_days        days the forecast finish must move later before a warning is sent; NULL = the default (2)
--   forecast_alerts_enabled    switch for the warning of this project
-- The project's start_date and due_date already exist and are rolled up from its tasks (2026_12_17_crm_project_management.sql);
-- there is no separate target date. A project's plan is the tasks' dates.
--
-- crm_project_forecasts: one row per project per day, written by the calculator (never by a user and never by the model):
--   the forecast finish, the milestone forecasts and the causes of the slip. The baseline is the planned finish of the first
--   day the project had a forecast, kept on every later row, so moving task dates later after the fact still counts as a slip.
--   When a warning is sent, it is written on the same day's row (alert_sent_at, alert_message, alert_message_source); the newest
--   row with alert_sent_at is the reference the next slip is measured from. Only the alert wording is written by the model.
--
-- Hand-run, idempotent. Apply once per environment.

BEGIN;

ALTER TABLE crm_projects ADD COLUMN IF NOT EXISTS slip_threshold_days integer;
ALTER TABLE crm_projects ADD COLUMN IF NOT EXISTS forecast_alerts_enabled boolean NOT NULL DEFAULT true;

ALTER TABLE crm_projects DROP CONSTRAINT IF EXISTS crm_projects_slip_threshold_check;
ALTER TABLE crm_projects ADD CONSTRAINT crm_projects_slip_threshold_check
    CHECK (slip_threshold_days IS NULL OR slip_threshold_days BETWEEN 1 AND 60);

COMMENT ON COLUMN crm_projects.slip_threshold_days IS 'Warn when the forecast finish moves this many days later; NULL uses the default.';
COMMENT ON COLUMN crm_projects.forecast_alerts_enabled IS 'Whether the early warning on a slipping forecast is on for this project.';

CREATE TABLE IF NOT EXISTS crm_project_forecasts (
    id                      bigserial PRIMARY KEY,
    uuid                    uuid NOT NULL DEFAULT gen_random_uuid(),
    crm_project_id          bigint NOT NULL REFERENCES crm_projects(id) ON DELETE CASCADE,
    snapshot_date           date NOT NULL,
    forecast_status         text NOT NULL,
    planned_finish          timestamp with time zone,
    baseline_finish         timestamp with time zone,
    forecast_finish         timestamp with time zone,
    slip_days               integer,
    delay_vs_baseline_days  integer,
    unscheduled_count       integer NOT NULL DEFAULT 0,
    milestones              json NOT NULL DEFAULT '[]'::json,
    slip_causes             json NOT NULL DEFAULT '[]'::json,
    critical_path           json NOT NULL DEFAULT '[]'::json,
    alert_sent_at           timestamp with time zone,
    alert_message           text,
    alert_message_source    text,
    iam_account_id          bigint NOT NULL REFERENCES iam_accounts(id),
    iam_user_id             bigint NOT NULL REFERENCES iam_users(id),
    created_at              timestamp with time zone DEFAULT now(),
    updated_at              timestamp with time zone DEFAULT now(),
    deleted_at              timestamp with time zone,
    CONSTRAINT crm_project_forecasts_status_check CHECK (forecast_status IN ('ok', 'no_forecast')),
    CONSTRAINT crm_project_forecasts_source_check CHECK (alert_message_source IS NULL OR alert_message_source IN ('ai', 'template', 'template_not_charged'))
);

CREATE UNIQUE INDEX IF NOT EXISTS crm_project_forecasts_uuid_idx ON crm_project_forecasts (uuid);
CREATE UNIQUE INDEX IF NOT EXISTS crm_project_forecasts_day_idx
    ON crm_project_forecasts (crm_project_id, snapshot_date) WHERE deleted_at IS NULL;
CREATE INDEX IF NOT EXISTS crm_project_forecasts_alert_idx
    ON crm_project_forecasts (crm_project_id, snapshot_date DESC) WHERE alert_sent_at IS NOT NULL AND deleted_at IS NULL;
CREATE INDEX IF NOT EXISTS crm_project_forecasts_account_idx
    ON crm_project_forecasts (iam_account_id) WHERE deleted_at IS NULL;

COMMENT ON COLUMN crm_project_forecasts.forecast_status IS 'ok, or no_forecast when the project has no dependencies or nothing schedulable (the forecast columns are then NULL).';
COMMENT ON COLUMN crm_project_forecasts.planned_finish IS 'Latest planned finish of the tasks that day (the project plan).';
COMMENT ON COLUMN crm_project_forecasts.baseline_finish IS 'Planned finish of the first day with a forecast, copied to every later row.';
COMMENT ON COLUMN crm_project_forecasts.slip_days IS 'Forecast finish minus planned finish of the same day.';
COMMENT ON COLUMN crm_project_forecasts.delay_vs_baseline_days IS 'Forecast finish minus baseline finish (negative = ahead).';
COMMENT ON COLUMN crm_project_forecasts.milestones IS 'Per milestone: planned_date, forecast_date, days_late, is_critical.';
COMMENT ON COLUMN crm_project_forecasts.slip_causes IS 'Tasks that moved the finish and the days each added, calculated in code.';
COMMENT ON COLUMN crm_project_forecasts.alert_message IS 'Text of the warning sent that day; wording only, every number comes from the other columns.';
COMMENT ON COLUMN crm_project_forecasts.alert_message_source IS 'ai = written by the model and billed to the project account; template = fixed text; template_not_charged = fixed text because the account could not be charged.';

COMMIT;

-- Rollback:
-- BEGIN;
-- DROP TABLE IF EXISTS crm_project_forecasts;
-- ALTER TABLE crm_projects DROP CONSTRAINT IF EXISTS crm_projects_slip_threshold_check;
-- ALTER TABLE crm_projects DROP COLUMN IF EXISTS forecast_alerts_enabled, DROP COLUMN IF EXISTS slip_threshold_days;
-- COMMIT;
