-- PostgreSQL
-- One row per project per day: the forecast finish, milestone forecasts and slip causes, plus the warning sent that day.
-- See schemas/changes/2026_12_19_crm_project_forecasts.sql for the rules.

CREATE TABLE crm_project_forecasts (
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

CREATE UNIQUE INDEX crm_project_forecasts_uuid_idx ON crm_project_forecasts (uuid);
CREATE UNIQUE INDEX crm_project_forecasts_day_idx
    ON crm_project_forecasts (crm_project_id, snapshot_date) WHERE deleted_at IS NULL;
CREATE INDEX crm_project_forecasts_alert_idx
    ON crm_project_forecasts (crm_project_id, snapshot_date DESC) WHERE alert_sent_at IS NOT NULL AND deleted_at IS NULL;
CREATE INDEX crm_project_forecasts_account_idx
    ON crm_project_forecasts (iam_account_id) WHERE deleted_at IS NULL;
